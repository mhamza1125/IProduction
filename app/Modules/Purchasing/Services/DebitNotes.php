<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\DebitNote;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vendor debit notes (P10). Posting (base currency):
 *   Dr Accounts Payable (vendor) total, Cr Purchase Returns and Allowances (net),
 *   Cr each input tax code's account (the input tax is reversed).
 * A note linked to a bill is set against it (up to the bill's balance); the rest
 * stays as vendor credit until applied to another bill or refunded.
 */
class DebitNotes
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly TaxEngine $taxes,
    ) {}

    /**
     * @param  array<string, mixed>  $header  vendor_id, vendor_bill_id, purchase_return_id, note_date, reason, notes
     * @param  list<array{description: string, amount: string, tax_group_id?: int|string|null}>  $lines
     */
    public function save(?DebitNote $note, array $header, array $lines): DebitNote
    {
        if ($note && ! $note->isDraft()) {
            throw new DocumentException("{$note->number} is {$note->status} and cannot be edited.");
        }
        if (trim((string) ($header['reason'] ?? '')) === '') {
            throw new DocumentException('A reason is required.');
        }
        $lines = array_values(array_filter($lines, fn ($l) => is_numeric($l['amount']) && Decimal::compare((string) $l['amount'], '0') > 0));
        if ($lines === []) {
            throw new DocumentException('Add at least one line with an amount.');
        }
        $vendor = Vendor::query()->findOrFail($header['vendor_id']);
        $bill = empty($header['vendor_bill_id']) ? null : VendorBill::query()->findOrFail($header['vendor_bill_id']);
        if ($bill && ($bill->vendor_id !== $vendor->id || $bill->posted_at === null)) {
            throw new DocumentException('Choose a posted bill of this vendor.');
        }
        $return = empty($header['purchase_return_id']) ? null : PurchaseReturn::query()->findOrFail($header['purchase_return_id']);
        if ($return && $return->vendor_id !== $vendor->id) {
            throw new DocumentException('That purchase return is from another vendor.');
        }
        $date = Carbon::parse($header['note_date']);

        return Atomic::save(function () use ($note, $header, $lines, $vendor, $bill, $return, $date) {
            $note ??= new DebitNote(['number' => $this->numbers->next('debit_note', $date), 'created_by' => auth()->id()]);
            $note->fill(['vendor_id' => $vendor->id, 'vendor_bill_id' => $bill?->id, 'purchase_return_id' => $return?->id, 'note_date' => $date->format('Y-m-d'),
                'reason' => trim((string) $header['reason']), 'notes' => $header['notes'] ?? null ?: null])->save();
            foreach ($note->lines()->get() as $old) {
                $this->taxes->record($old, []);
            }
            $note->lines()->delete();

            $groups = array_map(function ($l) {
                $g = $l['tax_group_id'] ?? null;
                if ($g !== null && $g !== '' && ! TaxGroup::query()->whereKey((int) $g)->exists()) {
                    throw new DocumentException('Choose an existing tax group.');
                }

                return $g === null || $g === '' ? null : (int) $g;
            }, $lines);
            $results = $this->taxes->calculate(array_map(fn ($l, $g) => ['amount' => Decimal::round((string) $l['amount']), 'codes' => $this->taxes->codes($g, $date)], $lines, $groups), false);
            $sub = '0';
            $tax = '0';
            foreach ($lines as $i => $l) {
                $line = $note->lines()->create(['description' => mb_substr((string) $l['description'], 0, 255), 'amount' => $results[$i]['net'], 'tax_group_id' => $groups[$i],
                    'tax_amount' => $results[$i]['tax'], 'sort_order' => $i]);
                $this->taxes->record($line, $results[$i]['taxes']);
                $sub = Decimal::add($sub, $results[$i]['net']);
                $tax = Decimal::add($tax, $results[$i]['tax']);
            }
            $note->forceFill(['subtotal' => $sub, 'tax_total' => $tax, 'total' => Decimal::add($sub, $tax)])->save();

            return $note;
        }, retry: $note === null);
    }

    public function post(DebitNote $note, ?string $overrideReason = null): DebitNote
    {
        $note = $this->workflow->post($note, function (DebitNote $n) {
            $vendor = $n->vendor()->firstOrFail();
            $entry = (new JournalEntry($n->note_date, base_currency(), "{$n->number} debit note to {$vendor->name}: {$n->reason}", $n))
                ->debit('accounts_payable', $n->total, $vendor)
                ->credit('purchase_returns', $n->subtotal);
            foreach ($this->taxes->byAccount($n->lines()->get()) as $accountId => $amount) {
                if (! Decimal::isZero($amount)) {
                    $entry->credit(GlAccount::query()->findOrFail($accountId), $amount, null, 'Input tax reversed');
                }
            }
            $this->journals->post($entry);

            if ($n->vendor_bill_id !== null) {
                $bill = VendorBill::query()->lockForUpdate()->findOrFail($n->vendor_bill_id);
                $amount = Decimal::compare($n->total, $bill->payableBalance()) < 0 ? $n->total : $bill->payableBalance();
                if (Decimal::compare($amount, '0') > 0) {
                    $bill->applyPayment($amount);
                    $n->forceFill(['applied_amount' => $amount])->save();
                }
            }
        }, $overrideReason);

        return $note;
    }

    /** Sets (more of) the note against another open bill of the vendor. */
    public function apply(DebitNote $note, VendorBill $bill, string $amount): void
    {
        DB::transaction(function () use ($note, $bill, $amount) {
            $note = DebitNote::query()->lockForUpdate()->findOrFail($note->id);
            $bill = VendorBill::query()->lockForUpdate()->findOrFail($bill->id);
            $amount = Decimal::round($amount);
            if ($note->posted_at === null || $bill->vendor_id !== $note->vendor_id) {
                throw new DocumentException('Choose a posted debit note and a bill of the same vendor.');
            }
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $note->unapplied()) > 0 || Decimal::compare($amount, $bill->payableBalance()) > 0) {
                throw new DocumentException("Up to {$note->unapplied()} of the note and {$bill->payableBalance()} of the bill can be set off.");
            }
            $bill->applyPayment($amount);
            $note->forceFill(['applied_amount' => Decimal::add($note->applied_amount, $amount)])->save();
            activity('documents')->performedOn($note)->event('applied')->withProperties(['bill' => $bill->number, 'amount' => $amount])->log('Applied to bill');
        });
    }

    /** The vendor pays back the unapplied part: Dr the money account, Cr Accounts Payable (vendor). */
    public function refund(DebitNote $note, MoneyAccount $account, string $amount, Carbon $date): void
    {
        DB::transaction(function () use ($note, $account, $amount, $date) {
            $note = DebitNote::query()->lockForUpdate()->findOrFail($note->id);
            $amount = Decimal::round($amount);
            if ($note->posted_at === null) {
                throw new DocumentException('Only posted debit notes can be refunded.');
            }
            if ($account->currency_code !== base_currency()) {
                throw new DocumentException('Refunds are received in a '.base_currency().' account.');
            }
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $note->unapplied()) > 0) {
                throw new DocumentException("Only {$note->unapplied()} of {$note->number} is open.");
            }
            $vendor = $note->vendor()->firstOrFail();
            $this->journals->post((new JournalEntry($date, base_currency(), "{$note->number} refund from {$vendor->name}", $note))
                ->debit($account, $amount)->credit('accounts_payable', $amount, $vendor));
            $note->forceFill(['refunded_amount' => Decimal::add($note->refunded_amount, $amount)])->save();
        });
    }
}
