<?php

namespace App\Modules\Purchasing\Actions;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;

/**
 * Posts a vendor bill for accepted receipts. The goods value is already in
 * Accounts Payable from the goods receipt, so the bill posts only its extras:
 * tax (Dr Taxes Payable), charges (Dr Freight) and deductions (Cr Other
 * Expenses), against the vendor's Accounts Payable. Billed quantity cannot
 * exceed the payable received quantity unless the user may override.
 */
class PostVendorBill
{
    public function __construct(
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
    ) {}

    public function __invoke(VendorBill $bill, ?string $overrideReason = null): VendorBill
    {
        return $this->workflow->post($bill, function (VendorBill $doc) {
            $lines = $doc->lines()->get();
            if ($lines->isEmpty()) {
                throw new DocumentException('Add at least one received line or expense line before posting.');
            }

            // Goods received since GRNI: the bill moves their value from GRNI to the vendor's payable.
            $grniCleared = '0';
            $grniBilled = '0';
            // Expense and service lines (no goods receipt): Dr the account, Cr the vendor.
            $expenses = [];
            foreach ($lines as $line) {
                if ($line->isExpense()) {
                    $account = GlAccount::query()->findOrFail($line->gl_account_id);
                    if (($problem = $account->postingProblem(false, false)) !== null || ! in_array($account->type, ['expense', 'cost', 'asset'], true)) {
                        throw new DocumentException($problem ?? "{$account->code} {$account->name} cannot be charged on a vendor bill.");
                    }
                    $expenses[] = [$account, (string) $line->amount, (string) ($line->description ?? '')];

                    continue;
                }
                $grnLine = GoodsReceiptLine::query()->with('receipt')->lockForUpdate()->findOrFail($line->goods_receipt_line_id);

                if ($grnLine->receipt->vendor_id !== $doc->vendor_id || $grnLine->receipt->posted_at === null) {
                    throw new DocumentException('Bills can only include posted receipts from this vendor.');
                }

                $newBilled = Decimal::add($grnLine->billed_qty, $line->quantity, Decimal::QUANTITY);
                if (Decimal::compare($newBilled, $grnLine->payable_qty) > 0 && ! auth()->user()?->can('vendor_bills.override')) {
                    throw new DocumentException("Billed quantity for {$grnLine->receipt->number} would exceed the accepted quantity.");
                }

                $fill = ['billed_qty' => $newBilled];
                if ($grnLine->grni_open !== null) {
                    $clear = Decimal::compare((string) $line->amount, (string) $grnLine->grni_open) > 0 ? (string) $grnLine->grni_open : (string) $line->amount;
                    $fill['grni_open'] = Decimal::sub((string) $grnLine->grni_open, $clear);
                    $grniCleared = Decimal::add($grniCleared, $clear);
                    $grniBilled = Decimal::add($grniBilled, (string) $line->amount);
                }
                $grnLine->forceFill($fill)->save();
                $poLine = PurchaseOrderLine::query()->lockForUpdate()->findOrFail($grnLine->purchase_order_line_id);
                $poLine->update(['billed_qty' => Decimal::add($poLine->billed_qty, $line->quantity, Decimal::QUANTITY)]);
            }

            $vendor = $doc->vendor;
            $entry = new JournalEntry($doc->bill_date, base_currency(), "{$doc->number} vendor bill {$doc->vendor_invoice_number}", $doc);
            $netExtra = Decimal::sub(Decimal::add($doc->tax_amount, $doc->charges_amount), $doc->deductions_amount);

            if ($doc->tax_group_id !== null) {
                // Input tax per code account (P7 tax engine).
                foreach (app(TaxEngine::class)->byAccount([$doc]) as $accountId => $amount) {
                    if (! Decimal::isZero($amount)) {
                        $entry->debit(GlAccount::query()->findOrFail($accountId), $amount, memo: 'Input tax on vendor bill');
                    }
                }
            } elseif (! Decimal::isZero($doc->tax_amount)) {
                $entry->debit('taxes_payable', $doc->tax_amount, memo: 'Tax on vendor bill');
            }
            if (! Decimal::isZero($doc->charges_amount)) {
                $entry->debit('freight', $doc->charges_amount, memo: 'Charges on vendor bill');
            }
            if (! Decimal::isZero($doc->deductions_amount)) {
                $entry->credit('other_expenses', $doc->deductions_amount, memo: 'Deductions on vendor bill');
            }
            if (Decimal::compare($grniCleared, '0') > 0) {
                $entry->debit('grni', $grniCleared, memo: 'Goods received, now billed');
            }
            // Billed beyond what is still in GRNI (goods already returned, override): a purchase difference.
            $overBilled = Decimal::sub($grniBilled, $grniCleared);
            if (Decimal::compare($overBilled, '0') > 0) {
                $entry->debit('purchase_returns', $overBilled, memo: 'Billed beyond the goods kept');
            }
            foreach ($expenses as [$account, $amount, $memo]) {
                $entry->debit($account, $amount, memo: $memo ?: 'Vendor bill expense');
            }
            $payable = Decimal::add(Decimal::add($netExtra, $grniBilled), Decimal::sum(array_column($expenses, 1)));
            if (Decimal::compare($payable, '0') > 0) {
                $entry->credit('accounts_payable', $payable, $vendor);
            } elseif (Decimal::isNegative($payable)) {
                $entry->debit('accounts_payable', ltrim($payable, '-'), $vendor);
            }

            if (count($entry->lines) >= 2) {
                $this->journals->post($entry);
            }
        }, $overrideReason);
    }
}
