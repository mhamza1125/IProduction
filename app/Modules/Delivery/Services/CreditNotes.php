<?php

namespace App\Modules\Delivery\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Delivery\Models\CreditNote;
use App\Modules\Delivery\Models\DeliveryReturn;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\People\Models\Customer;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Brick\Math\RoundingMode;
use Carbon\Carbon;

/**
 * Credit notes (specification, Module 9): reduce what the customer owes in
 * the customer's currency, after a return, a price correction or another
 * approved adjustment. Posting: Dr Sales (Dr Taxes Payable for tax),
 * Cr Accounts Receivable. When linked to an invoice the credit is set
 * against it; any rest stays as customer credit (used later, or refunded).
 */
class CreditNotes
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly Invoices $invoices,
        private readonly TaxEngine $taxes,
    ) {}

    /**
     * @param  array<string, mixed>  $header  customer_id, invoice_id, delivery_return_id, credit_date, reason, notes
     *                                        Tax per line: `tax_group_id` (tax engine, same codes as the invoice so the same accounts are
     *                                        reversed) or the older flat `tax_rate`. `prices_include_tax` in the header: amounts include tax.
     * @param  list<array{description: string, amount: string, tax_rate?: string|null, tax_group_id?: int|string|null}>  $lines
     */
    public function save(?CreditNote $note, array $header, array $lines): CreditNote
    {
        if ($note && ! $note->isDraft()) {
            throw new DocumentException("{$note->number} is {$note->status} and cannot be edited.");
        }
        if (trim((string) ($header['reason'] ?? '')) === '') {
            throw new DocumentException('A reason is required.');
        }
        $lines = array_values(array_filter($lines, fn ($l) => Decimal::compare((string) ($l['amount'] ?: '0'), '0') > 0));
        if ($lines === []) {
            throw new DocumentException('Add at least one line with an amount.');
        }
        $customer = Customer::query()->findOrFail($header['customer_id']);
        $invoice = empty($header['invoice_id']) ? null : Invoice::query()->findOrFail($header['invoice_id']);
        if ($invoice && ($invoice->customer_id !== $customer->id || ! $invoice->isPosted())) {
            throw new DocumentException('Choose a posted invoice of this customer.');
        }
        $return = empty($header['delivery_return_id']) ? null : DeliveryReturn::query()->findOrFail($header['delivery_return_id']);
        if ($return && $return->customer_id !== $customer->id) {
            throw new DocumentException('That return is from another customer.');
        }

        return Atomic::save(function () use ($note, $header, $lines, $customer, $invoice, $return) {
            $note ??= new CreditNote(['number' => $this->numbers->next('credit_note', Carbon::parse($header['credit_date'])), 'created_by' => auth()->id()]);
            $note->fill([
                'customer_id' => $customer->id, 'currency_code' => $invoice->currency_code ?? $customer->currency_code,
                'invoice_id' => $invoice?->id, 'delivery_return_id' => $return?->id, 'credit_date' => $header['credit_date'],
                'reason' => $header['reason'], 'notes' => $header['notes'] ?? null ?: null, 'prices_include_tax' => (bool) ($header['prices_include_tax'] ?? false),
            ])->save();
            foreach ($note->lines()->get() as $old) {
                $this->taxes->record($old, []);
            }
            $note->lines()->delete();
            $date = Carbon::parse($header['credit_date']);
            $groups = array_map(function ($l) {
                $g = $l['tax_group_id'] ?? null;
                if ($g !== null && $g !== '' && ! TaxGroup::query()->whereKey((int) $g)->exists()) {
                    throw new DocumentException('Choose an existing tax group.');
                }

                return $g === null || $g === '' ? null : (int) $g;
            }, $lines);
            $engine = array_filter($groups, fn ($g) => $g !== null);
            $results = $this->taxes->calculate(array_map(fn ($k) => ['amount' => Decimal::round((string) $lines[$k]['amount']), 'codes' => $this->taxes->codes($groups[$k], $date)], array_keys($engine)), $note->prices_include_tax);
            $byLine = array_combine(array_keys($engine), $results ?: []) ?: [];
            $sub = '0';
            $tax = '0';
            foreach ($lines as $i => $l) {
                $amount = Decimal::round((string) $l['amount']);
                $rate = ($l['tax_rate'] ?? '') === '' || $l['tax_rate'] === null ? null : Decimal::round((string) $l['tax_rate']);
                if (isset($byLine[$i])) {
                    $amount = $byLine[$i]['net'];
                    $t = $byLine[$i]['tax'];
                    $rate = Decimal::round(Decimal::sum(array_map(fn ($x) => $x['rate'], $byLine[$i]['taxes'])));
                } else {
                    $t = $rate === null ? '0.00' : (string) Decimal::of($amount)->multipliedBy($rate)->dividedBy('100', 2, RoundingMode::HalfUp);
                }
                $line = $note->lines()->create(['description' => $l['description'], 'amount' => $amount, 'tax_group_id' => $groups[$i], 'tax_rate' => $rate, 'tax_amount' => $t, 'sort_order' => $i]);
                $this->taxes->record($line, $byLine[$i]['taxes'] ?? []);
                $sub = Decimal::add($sub, $amount);
                $tax = Decimal::add($tax, $t);
            }
            $note->forceFill(['subtotal' => $sub, 'tax_total' => $tax, 'total' => Decimal::add($sub, $tax)])->save();

            return $note;
        }, retry: $note === null);
    }

    public function post(CreditNote $note, ?string $overrideReason = null): CreditNote
    {
        $note = $this->workflow->post($note, function (CreditNote $n) {
            $entry = new JournalEntry($n->credit_date, $n->currency_code, "{$n->number} credit to {$n->customer->name}: {$n->reason}", $n);
            // Against an invoice: the same sales accounts and dimensions the invoice credited, in proportion.
            foreach ($this->salesSplit($n) as [$account, $amount, $d1, $d2]) {
                $entry->debit($account, $amount);
                if ($d1 !== null || $d2 !== null) {
                    $entry->dims($d1, $d2);
                }
            }
            // Reverse the tax on the accounts it was charged to.
            $lines = $n->lines()->get();
            $flat = Decimal::sum($lines->whereNull('tax_group_id')->pluck('tax_amount'));
            if (Decimal::compare($flat, '0') > 0) {
                $entry->debit('taxes_payable', $flat);
            }
            foreach ($this->taxes->byAccount($lines->whereNotNull('tax_group_id')) as $accountId => $amount) {
                if (! Decimal::isZero($amount)) {
                    $entry->debit(GlAccount::query()->findOrFail($accountId), $amount);
                }
            }
            $entry->credit('accounts_receivable', $n->total, $n->customer);
            $this->journals->post($entry);

            // Set it against its invoice in the same transaction, so the note is never posted but unapplied.
            if ($n->invoice_id) {
                $invoice = Invoice::query()->lockForUpdate()->findOrFail($n->invoice_id);
                $amount = Decimal::compare($n->total, $invoice->balance()) < 0 ? $n->total : $invoice->balance();
                if (Decimal::compare($amount, '0') > 0) {
                    $this->invoices->allocate($invoice, $n, $amount, $n->credit_date);
                }
            }
        }, $overrideReason);

        return $note;
    }

    /**
     * How the credit note's subtotal splits over sales accounts: like its invoice (Sales, or Sales of
     * Rejected Goods for orders selling rejected stock, by the item's dimensions), else all to Sales.
     *
     * @return list<array{0: string, 1: string, 2: int|null, 3: int|null}>
     */
    private function salesSplit(CreditNote $note): array
    {
        $invoice = $note->invoice_id ? Invoice::query()->with(['lines.orderLine.order', 'lines.variant.item'])->find($note->invoice_id) : null;
        if ($invoice === null || $invoice->lines->isEmpty()) {
            return [['sales', (string) $note->subtotal, null, null]];
        }
        $groups = $invoice->lines->groupBy(fn ($l) => ($l->orderLine->order->sells_rejected_stock ? 'sales_rejected' : 'sales').'|'.($l->variant->item->dimension1_id ?? '').'|'.($l->variant->item->dimension2_id ?? ''))
            ->map(fn ($g) => Decimal::sum($g->pluck('amount')->map(fn ($a) => (string) $a)->all()));
        $base = Decimal::sum($groups->values()->all());
        if (Decimal::compare($base, '0') <= 0) {
            return [['sales', (string) $note->subtotal, null, null]];
        }
        $out = [];
        $left = (string) $note->subtotal;
        $keys = $groups->keys()->all();
        foreach ($keys as $i => $key) {
            // The last share takes the rounding, so the split adds up exactly.
            $share = $i === count($keys) - 1 ? $left : Decimal::round(Decimal::div(Decimal::mul((string) $note->subtotal, $groups[$key], 8), $base, 8));
            $left = Decimal::sub($left, $share);
            [$account, $d1, $d2] = explode('|', (string) $key);
            if (! Decimal::isZero($share)) {
                $out[] = [$account, $share, $d1 === '' ? null : (int) $d1, $d2 === '' ? null : (int) $d2];
            }
        }

        return $out;
    }
}
