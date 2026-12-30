<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Cheque;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentAllocation;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\ReceiptAllocation;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Finance\Payable;
use App\Support\Finance\Receivable;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cheque register (P25), including post-dated cheques.
 *
 * Received cheques: a receipt with a cheque number goes into a "Cheques in
 * Hand" money account (one per currency, created when first needed) instead
 * of the bank. Clearing moves the money: Dr Bank, Cr Cheques in Hand. A
 * receipt posted straight to a bank account starts as "deposited" and clears
 * without a journal. Bounced or returned: the receipt's journal is reversed
 * (its exact mirror), the invoices it paid are re-opened with negative
 * allocations, and the receipt is marked reversed. Optional bank charges are
 * booked to Bank Charges.
 *
 * Issued cheques: a payment with a cheque number. Clearing only records the
 * date (the payment already credited the bank). Bounced or cancelled (stop
 * payment): the payment's journal is reversed and the bills it paid re-opened.
 *
 * Nothing is edited or deleted: every change is a new journal or allocation row.
 */
class Cheques
{
    public function __construct(private readonly JournalPoster $journals, private readonly MoneyAccounts $accounts) {}

    /** The "Cheques in Hand" money account for a currency, created on first use. */
    public function inHandAccount(string $currency): MoneyAccount
    {
        $key = 'cheques_in_hand:'.$currency;

        return MoneyAccount::query()->where('system_key', $key)->first() ?? DB::transaction(function () use ($currency, $key) {
            $name = $currency === base_currency() ? 'Cheques in Hand' : "Cheques in Hand ({$currency})";
            $account = $this->accounts->create(['name' => $name, 'type' => MoneyAccount::CASH, 'currency_code' => $currency,
                'notes' => 'Customer cheques received and not yet cleared (P25).']);
            $account->forceFill(['system_key' => $key, 'allow_overdraft' => false])->save();

            return $account;
        });
    }

    public function isInHandAccount(MoneyAccount $account): bool
    {
        return str_starts_with((string) $account->system_key, 'cheques_in_hand:');
    }

    /** Registers the cheque of a receipt being posted (inside its transaction). */
    public function fromReceipt(Receipt $receipt): ?Cheque
    {
        if (trim((string) $receipt->cheque_no) === '') {
            return null;
        }
        $account = $receipt->moneyAccount()->firstOrFail();
        $inHand = $this->isInHandAccount($account);

        return $this->create([
            'direction' => Cheque::RECEIVED, 'cheque_no' => trim((string) $receipt->cheque_no), 'bank_name' => $receipt->cheque_bank ?: null,
            'cheque_date' => ($receipt->cheque_date ?? $receipt->receipt_date)->format('Y-m-d'), 'amount' => $receipt->net_received,
            'currency_code' => $receipt->currency_code, 'party_type' => $receipt->customer()->firstOrFail()->getMorphClass(), 'party_id' => $receipt->customer_id,
            'receipt_id' => $receipt->id, 'money_account_id' => $inHand ? null : $account->id,
            'status' => $inHand ? 'in_hand' : 'deposited', 'deposited_on' => $inHand ? null : $receipt->receipt_date->format('Y-m-d'),
        ]);
    }

    /** Registers the cheque of a payment being posted (inside its transaction). */
    public function fromPayment(Payment $payment): ?Cheque
    {
        if (trim((string) $payment->cheque_no) === '') {
            return null;
        }

        return $this->create([
            'direction' => Cheque::ISSUED, 'cheque_no' => trim((string) $payment->cheque_no), 'bank_name' => null,
            'cheque_date' => ($payment->cheque_date ?? $payment->payment_date)->format('Y-m-d'), 'amount' => Decimal::sub((string) $payment->amount, (string) ($payment->withholding_amount ?? '0')),
            'currency_code' => base_currency(), 'party_type' => $payment->payee_type, 'party_id' => $payment->payee_id,
            'payment_id' => $payment->id, 'money_account_id' => $payment->money_account_id, 'status' => 'issued',
        ]);
    }

    /** @param  array<string, mixed>  $values */
    private function create(array $values): Cheque
    {
        $exists = Cheque::query()->where('direction', $values['direction'])->where('cheque_no', $values['cheque_no'])
            ->where('party_type', $values['party_type'])->where('party_id', $values['party_id'])
            ->when($values['bank_name'], fn ($q, $b) => $q->where('bank_name', $b), fn ($q) => $q->whereNull('bank_name'))
            ->whereNotIn('status', ['bounced', 'returned', 'cancelled'])->exists();
        if ($exists) {
            throw new DocumentException("Cheque {$values['cheque_no']} is already registered for this party.");
        }

        return Cheque::query()->create($values + ['created_by' => auth()->id()]);
    }

    /** A received cheque taken to the bank (no money moves until it clears). */
    public function deposit(Cheque $cheque, MoneyAccount $bank, CarbonInterface $date): Cheque
    {
        return $this->locked($cheque, function (Cheque $c) use ($bank, $date) {
            $this->expect($c, Cheque::RECEIVED, ['in_hand'], 'deposited');
            $this->assertBank($c, $bank);
            $c->forceFill(['status' => 'deposited', 'money_account_id' => $bank->id, 'deposited_on' => $date->format('Y-m-d')])->save();

            return $c;
        });
    }

    /** Cleared by the bank: a received cheque in hand moves to the bank account. */
    public function clear(Cheque $cheque, CarbonInterface $date, ?MoneyAccount $bank = null): Cheque
    {
        return $this->locked($cheque, function (Cheque $c) use ($date, $bank) {
            if ($c->direction === Cheque::ISSUED) {
                $this->expect($c, Cheque::ISSUED, ['issued'], 'cleared');
                $c->forceFill(['status' => 'cleared', 'cleared_on' => $date->format('Y-m-d')])->save();

                return $c;
            }
            $this->expect($c, Cheque::RECEIVED, ['in_hand', 'deposited'], 'cleared');
            $target = $c->money_account_id ? $c->moneyAccount()->firstOrFail() : $bank;
            if ($target === null) {
                throw new DocumentException('Choose the bank account the cheque was cleared into.');
            }
            $this->assertBank($c, $target);
            $receipt = $c->receipt()->firstOrFail();
            $journalId = null;
            $from = $receipt->moneyAccount()->firstOrFail();
            if ($this->isInHandAccount($from)) {
                $entry = (new JournalEntry($date, $c->currency_code, "Cheque {$c->cheque_no} cleared ({$receipt->number})", $c))
                    ->debit($target, $c->amount)->credit($from, $c->amount);
                $journalId = $this->journals->post($entry)->id;
            }
            $c->forceFill(['status' => 'cleared', 'cleared_on' => $date->format('Y-m-d'), 'money_account_id' => $target->id,
                'deposited_on' => $c->deposited_on ?? $date->format('Y-m-d'), 'clearing_journal_id' => $journalId])->save();

            return $c;
        });
    }

    /**
     * Bounced: the receipt or payment is reversed. Bank charges on a bounced
     * received cheque are booked against the bank account given.
     */
    public function bounce(Cheque $cheque, CarbonInterface $date, string $reason, ?string $charges = null, ?MoneyAccount $chargesFrom = null): Cheque
    {
        return $this->reverseCheque($cheque, $date, $reason, 'bounced', ['in_hand', 'deposited', 'issued'], $charges, $chargesFrom);
    }

    /** A received cheque given back to the customer before it was deposited. */
    public function returnToCustomer(Cheque $cheque, CarbonInterface $date, string $reason): Cheque
    {
        if ($cheque->direction !== Cheque::RECEIVED) {
            throw new DocumentException('Only received cheques are returned; cancel an issued cheque instead.');
        }

        return $this->reverseCheque($cheque, $date, $reason, 'returned', ['in_hand']);
    }

    /** An issued cheque stopped or cancelled before it was cleared. */
    public function cancel(Cheque $cheque, CarbonInterface $date, string $reason): Cheque
    {
        if ($cheque->direction !== Cheque::ISSUED) {
            throw new DocumentException('Only issued cheques are cancelled; return or bounce a received cheque instead.');
        }

        return $this->reverseCheque($cheque, $date, $reason, 'cancelled', ['issued']);
    }

    /** @param  list<string>  $from */
    private function reverseCheque(Cheque $cheque, CarbonInterface $date, string $reason, string $to, array $from, ?string $charges = null, ?MoneyAccount $chargesFrom = null): Cheque
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason.');
        }

        return $this->locked($cheque, function (Cheque $c) use ($date, $reason, $to, $from, $charges, $chargesFrom) {
            $this->expect($c, $c->direction, $from, $to);
            $label = Cheque::STATUSES[$to];
            $document = $c->direction === Cheque::RECEIVED ? $c->receipt()->lockForUpdate()->firstOrFail() : $c->payment()->lockForUpdate()->firstOrFail();
            $journal = Journal::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())
                ->whereNull('reverses_journal_id')->orderBy('id')->first() ?? throw new DocumentException("{$document->getAttribute('number')} has no posted journal.");
            $why = "Cheque {$c->cheque_no} ".strtolower($label).": {$reason}";

            if ($document instanceof Receipt) {
                $this->unallocateReceipt($document, $c, $date);
            } else {
                /** @var Payment $document */
                $this->unallocatePayment($document, $date);
            }
            $reversal = $this->journals->reverse($journal, $date, $why, $c, allowOverdraft: true);
            $document->forceFill(['status' => 'reversed', 'cancelled_at' => now(), 'cancelled_by' => auth()->id(), 'cancel_reason' => mb_substr($why, 0, 255)])->save();

            if ($charges !== null && Decimal::compare($charges, '0') > 0) {
                if ($chargesFrom === null) {
                    throw new DocumentException('Choose the bank account that charged for the bounced cheque.');
                }
                $this->journals->post((new JournalEntry($date, $chargesFrom->currency_code, "Bank charges: cheque {$c->cheque_no} bounced", $c))->allowOverdraft()
                    ->debit('bank_charges', Decimal::round($charges))->credit($chargesFrom, Decimal::round($charges)));
            }
            $c->forceFill(['status' => $to, 'bounced_on' => $date->format('Y-m-d'), 'reason' => mb_substr($reason, 0, 255), 'reversal_journal_id' => $reversal->id])->save();
            activity('cheques')->performedOn($c)->event($to)->withProperties(['reason' => $reason, 'reversal' => $reversal->number])->log("Cheque {$to}");

            return $c;
        });
    }

    /** Re-opens the invoices a receipt paid (negative allocation rows). $source: the cheque or the reversal's document. */
    public function unallocateReceipt(Receipt $receipt, Model $source, CarbonInterface $date): void
    {
        $rows = ReceiptAllocation::query()->where('receipt_id', $receipt->id)->get();
        $planned = Decimal::sum(array_map(fn ($a) => (string) $a['amount'], $receipt->planned_allocations ?? []));
        if (Decimal::compare(Decimal::sum($rows->pluck('amount')), $planned) !== 0) {
            throw new DocumentException("Part of {$receipt->number}'s advance was later set against invoices. Undo that first.");
        }
        foreach ($rows->groupBy(fn ($r) => $r->receivable_type.'#'.$r->receivable_id) as $group) {
            $first = $group->first();
            $amount = Decimal::sum($group->pluck('amount'));
            if (Decimal::isZero($amount)) {
                continue;
            }
            $target = $first->receivable()->lockForUpdate()->first();
            if ($target instanceof Receivable) {
                $target->applyReceipt($source, Decimal::mul($amount, '-1'), $date);
            }
            ReceiptAllocation::query()->create(['receipt_id' => $receipt->id, 'receivable_type' => $first->receivable_type, 'receivable_id' => $first->receivable_id,
                'allocation_date' => $date->format('Y-m-d'), 'amount' => Decimal::mul($amount, '-1'), 'created_by' => auth()->id()]);
        }
        $receipt->forceFill(['allocated_amount' => '0.00'])->save();
    }

    /** Re-opens the bills, payroll lines… a payment paid (negative allocation rows). */
    public function unallocatePayment(Payment $payment, CarbonInterface $date): void
    {
        if ($payment->withholding_tax_code_id !== null && Decimal::compare((string) $payment->withholding_amount, '0') > 0) {
            throw new DocumentException("{$payment->number} withheld tax; reverse it with a journal voucher so the withholding statement stays right.");
        }
        foreach (PaymentAllocation::query()->where('payment_id', $payment->id)->get()->groupBy(fn ($r) => $r->allocatable_type.'#'.$r->allocatable_id) as $group) {
            $first = $group->first();
            $amount = Decimal::sum($group->pluck('amount'));
            if (Decimal::isZero($amount)) {
                continue;
            }
            $target = $first->allocatable()->lockForUpdate()->first();
            if ($target instanceof Payable) {
                $target->applyPayment(Decimal::mul($amount, '-1'));
            }
            PaymentAllocation::query()->create(['payment_id' => $payment->id, 'allocatable_type' => $first->allocatable_type,
                'allocatable_id' => $first->allocatable_id, 'amount' => Decimal::mul($amount, '-1')]);
        }
        $payment->forceFill(['allocated_amount' => '0.00'])->save();
    }

    /** @param  list<string>  $from */
    private function expect(Cheque $cheque, string $direction, array $from, string $action): void
    {
        if ($cheque->direction !== $direction || ! in_array($cheque->status, $from, true)) {
            throw new DocumentException("Cheque {$cheque->cheque_no} is ".strtolower(Cheque::STATUSES[$cheque->status] ?? $cheque->status)."; it cannot be {$action} now.");
        }
    }

    private function assertBank(Cheque $cheque, MoneyAccount $bank): void
    {
        // Read the stored flag: a model created in this request may not have the database default loaded.
        $active = (bool) MoneyAccount::query()->whereKey($bank->id)->value('is_active');
        if ($bank->currency_code !== $cheque->currency_code || $this->isInHandAccount($bank) || ! $active) {
            throw new DocumentException("Choose an active {$cheque->currency_code} bank or cash account.");
        }
    }

    /**
     * @template T
     *
     * @param  callable(Cheque): T  $action
     * @return T
     */
    private function locked(Cheque $cheque, callable $action): mixed
    {
        return DB::transaction(fn () => $action(Cheque::query()->lockForUpdate()->findOrFail($cheque->id)));
    }

    /**
     * Open cheques whose date falls in the period (post-dated cheques due).
     *
     * @return Builder<Cheque>
     */
    public function dueQuery(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return Cheque::query()->with('party')->whereIn('status', Cheque::OPEN)
            ->whereBetween('cheque_date', [Carbon::parse($from)->toDateString(), Carbon::parse($to)->toDateString()])->orderBy('cheque_date');
    }
}
