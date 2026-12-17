<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\ReceiptAllocation;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\People\Models\Customer;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Finance\Receivable;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Customer receipts (specification, Module 10). Everything stays in the
 * customer's currency; no exchange rate is used.
 *
 *   amount cleared from the customer = deductions + net received
 *   Dr deposit account (net), Dr each deduction head,
 *   Cr Accounts Receivable (allocated to invoices), Cr Customer Advances (rest).
 *
 * The advance can be set against an invoice later: Dr Customer Advances, Cr Accounts Receivable.
 */
class Receipts
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly Receivables $receivables,
    ) {}

    /**
     * @param  array<string, mixed>  $header  receipt_date, customer_id, amount, money_account_id, reference, notes,
     *                                        cheque_no, cheque_bank, cheque_date, cheque_in_hand (P25)
     *                                        A deduction can name a withholding tax code (`tax_code_id`, type wht_sales): its account is the code's.
     * @param  list<array{gl_account_id: int|null, amount: string, memo?: string|null, tax_code_id?: int|null}>  $deductions
     * @param  list<array{type: string, id: int, amount: string}>  $allocations
     */
    public function save(?Receipt $receipt, array $header, array $deductions, array $allocations): Receipt
    {
        if ($receipt && ! $receipt->isDraft()) {
            throw new DocumentException("{$receipt->number} is {$receipt->status} and cannot be edited.");
        }
        $customer = Customer::query()->findOrFail($header['customer_id']);
        if (! $customer->is_active && ($receipt === null || $receipt->customer_id !== $customer->id)) {
            throw new DocumentException("{$customer->name} is inactive and cannot be picked for a new receipt.");
        }
        // A cheque kept in hand goes to the Cheques in Hand account until it clears (P25).
        $chequeNo = trim((string) ($header['cheque_no'] ?? ''));
        if ($chequeNo !== '' && ! empty($header['cheque_in_hand'])) {
            $header['money_account_id'] = app(Cheques::class)->inHandAccount($customer->currency_code)->id;
        } elseif (! empty($header['cheque_in_hand'])) {
            throw new DocumentException('Enter the cheque number to keep the cheque in hand.');
        }
        $account = MoneyAccount::query()->findOrFail($header['money_account_id']);
        if (app(Cheques::class)->isInHandAccount($account) && $chequeNo === '') {
            throw new DocumentException('Cheques in Hand needs the cheque number.');
        }
        if ($account->currency_code !== $customer->currency_code) {
            throw new DocumentException("{$customer->name} pays in {$customer->currency_code}; choose a {$customer->currency_code} account. Convert to ".base_currency().' with a Currency Conversion.');
        }
        if (! $account->is_active) {
            throw new DocumentException("{$account->name} is inactive.");
        }
        $amount = Decimal::round((string) $header['amount']);
        if (Decimal::compare($amount, '0') <= 0) {
            throw new DocumentException('The amount must be above zero.');
        }
        $deductions = array_values(array_filter($deductions, fn ($d) => Decimal::compare((string) ($d['amount'] ?: '0'), '0') > 0));
        $deducted = Decimal::sum(array_map(fn ($d) => (string) $d['amount'], $deductions));
        $net = Decimal::sub($amount, $deducted);
        if (Decimal::isNegative($net)) {
            throw new DocumentException('Deductions are more than the amount cleared.');
        }
        foreach ($deductions as $k => $d) {
            if (! empty($d['tax_code_id'])) {
                $code = TaxCode::query()->whereKey($d['tax_code_id'])->where('type', 'wht_sales')->first() ?? throw new DocumentException('Choose a withholding tax code for tax deducted by the customer.');
                $deductions[$k]['gl_account_id'] = $d['gl_account_id'] = $code->account()->id;
            }
            $head = GlAccount::query()->findOrFail($d['gl_account_id']);
            if (! in_array($head->type, ['expense', 'cost', 'asset'], true)) {
                throw new DocumentException("{$head->name} cannot be a deduction head.");
            }
        }
        $allocations = array_values(array_filter($allocations, fn ($a) => Decimal::compare((string) ($a['amount'] ?: '0'), '0') > 0));
        if (Decimal::compare(Decimal::sum(array_map(fn ($a) => (string) $a['amount'], $allocations)), $amount) > 0) {
            throw new DocumentException('Allocations exceed the amount cleared.');
        }

        return Atomic::save(function () use ($receipt, $header, $customer, $amount, $net, $deductions, $allocations, $chequeNo) {
            $receipt ??= new Receipt(['number' => $this->numbers->next('receipt', Carbon::parse($header['receipt_date'])), 'created_by' => auth()->id()]);
            $receipt->fill([
                'receipt_date' => $header['receipt_date'], 'customer_id' => $customer->id, 'currency_code' => $customer->currency_code,
                'amount' => $amount, 'money_account_id' => $header['money_account_id'], 'net_received' => $net,
                'reference' => $header['reference'] ?? null ?: null, 'notes' => $header['notes'] ?? null ?: null,
                'cheque_no' => $chequeNo ?: null, 'cheque_bank' => trim((string) ($header['cheque_bank'] ?? '')) ?: null,
                'cheque_date' => $chequeNo !== '' ? (($header['cheque_date'] ?? null) ?: $header['receipt_date']) : null,
                'planned_allocations' => $allocations ?: null,
                'exchange_rate' => $this->chosenRate($header, $customer->currency_code, Carbon::parse($header['receipt_date'])),
            ])->save();
            $receipt->deductions()->delete();
            foreach ($deductions as $d) {
                $receipt->deductions()->create(['gl_account_id' => $d['gl_account_id'], 'tax_code_id' => ($d['tax_code_id'] ?? null) ?: null, 'amount' => Decimal::round((string) $d['amount']), 'memo' => $d['memo'] ?? null ?: null]);
            }

            return $receipt;
        }, retry: $receipt === null);
    }

    public function post(Receipt $receipt, ?string $overrideReason = null): Receipt
    {
        return $this->workflow->post($receipt, function (Receipt $r) {
            $customer = $r->customer()->firstOrFail();
            $entry = (new JournalEntry($r->receipt_date, $r->currency_code, "{$r->number} received from {$customer->name}".($r->reference ? " ({$r->reference})" : ''), $r));
            if (Decimal::compare($r->net_received, '0') > 0) {
                $entry->debit($r->moneyAccount()->firstOrFail(), $r->net_received);
            }
            foreach ($r->deductions()->with('account')->get() as $d) {
                $entry->debit($d->account, $d->amount, null, $d->memo ?? 'Deduction');
            }

            $allocated = '0';
            $allocatedBase = '0';
            $fx = app(ExchangeRates::class)->enabled();
            $receiptRate = $fx ? ((string) ($r->exchange_rate ?? '') ?: app(ExchangeRates::class)->requireRate($r->currency_code, $r->receipt_date)) : null;
            $entry->withRate($receiptRate);
            foreach ($r->planned_allocations ?? [] as $row) {
                $target = $this->receivable($row['type'], (int) $row['id']);
                $this->assertAllocatable($target, $customer, $r->currency_code, (string) $row['amount']);
                $amount = Decimal::round((string) $row['amount']);
                $target->applyReceipt($r, $amount, $r->receipt_date);
                ReceiptAllocation::query()->create(['receipt_id' => $r->id, 'receivable_type' => $target->getMorphClass(), 'receivable_id' => $target->getKey(),
                    'allocation_date' => $r->receipt_date, 'amount' => $amount, 'created_by' => auth()->id()]);
                $allocated = Decimal::add($allocated, $amount);
                if ($fx) {
                    // The receivable is relieved at the rate it was booked at; the difference is realized.
                    $allocatedBase = Decimal::add($allocatedBase, Decimal::mul($amount, $this->bookedRate($target, (string) $receiptRate), 8));
                }
            }
            $advance = Decimal::sub($r->amount, $allocated);
            if (Decimal::compare($allocated, '0') > 0) {
                $entry->credit('accounts_receivable', $allocated, $customer, null, $fx ? Decimal::round($allocatedBase) : null);
                $entry->realizeTo('fx_gain_loss');
            }
            if (Decimal::compare($advance, '0') > 0) {
                $entry->credit('customer_advances', $advance, $customer, 'Advance');
            }
            $this->journals->post($entry);
            $r->forceFill(['allocated_amount' => $allocated])->save();
            app(Cheques::class)->fromReceipt($r);
        }, $overrideReason);
    }

    /** Sets part of a receipt's advance against an invoice: Dr Customer Advances, Cr Accounts Receivable. */
    public function applyAdvance(Receipt $receipt, Model&Receivable $target, string $amount, CarbonInterface $date): ReceiptAllocation
    {
        return DB::transaction(function () use ($receipt, $target, $amount, $date) {
            $r = Receipt::query()->lockForUpdate()->findOrFail($receipt->id);
            $amount = Decimal::round($amount);
            if (! $r->isPosted()) {
                throw new DocumentException('Only posted receipts can be allocated.');
            }
            if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($amount, $r->unallocated()) > 0) {
                throw new DocumentException("Only {$r->unallocated()} of {$r->number} is unallocated.");
            }
            $customer = $r->customer()->firstOrFail();
            $target = $this->receivable($target->getMorphClass(), (int) $target->getKey());
            $this->assertAllocatable($target, $customer, $r->currency_code, $amount);

            $entry = (new JournalEntry($date, $r->currency_code, "{$r->number} advance applied to {$target->receivableLabel()}", $r))
                ->debit('customer_advances', $amount, $customer)->credit('accounts_receivable', $amount, $customer);
            if (app(ExchangeRates::class)->enabled()) {
                // The advance leaves at the receipt's rate, the receivable at the invoice's: the difference is realized.
                $receiptRate = (string) (DB::table('journals')->where('source_type', $r->getMorphClass())->where('source_id', $r->id)->whereNull('reverses_journal_id')->orderBy('id')->value('exchange_rate')
                    ?? app(ExchangeRates::class)->requireRate($r->currency_code, $date));
                $entry = (new JournalEntry($date, $r->currency_code, "{$r->number} advance applied to {$target->receivableLabel()}", $r))->withRate($receiptRate)
                    ->debit('customer_advances', $amount, $customer)
                    ->credit('accounts_receivable', $amount, $customer, null, Decimal::round(Decimal::mul($amount, $this->bookedRate($target, $receiptRate), 8)))
                    ->realizeTo('fx_gain_loss');
            }
            $journal = $this->journals->post($entry);
            $target->applyReceipt($r, $amount, $date);
            $r->forceFill(['allocated_amount' => Decimal::add($r->allocated_amount, $amount)])->save();

            return ReceiptAllocation::query()->create(['receipt_id' => $r->id, 'receivable_type' => $target->getMorphClass(), 'receivable_id' => $target->getKey(),
                'allocation_date' => $date->format('Y-m-d'), 'amount' => $amount, 'from_advance' => true, 'journal_id' => $journal->id, 'created_by' => auth()->id()]);
        });
    }

    /**
     * A chosen exchange rate (P8): foreign currency only; a rate other than the table's needs exchange_rates.override.
     *
     * @param  array<string, mixed>  $header
     */
    private function chosenRate(array $header, string $currency, Carbon $date): ?string
    {
        $rate = $header['exchange_rate'] ?? null;
        if ($rate === null || $rate === '' || $currency === base_currency()) {
            return null;
        }
        if (! is_numeric($rate) || Decimal::compare((string) $rate, '0') <= 0) {
            throw new DocumentException('The exchange rate must be above zero.');
        }
        $table = app(ExchangeRates::class)->rateOn($currency, $date);
        if (($table === null || Decimal::compare((string) $rate, $table) !== 0) && ! auth()->user()?->can('exchange_rates.override')) {
            throw new DocumentException('Choosing an exchange rate needs permission.');
        }

        return Decimal::round((string) $rate, 8);
    }

    /** The rate a receivable was booked at (its posting journal), else the given rate. */
    private function bookedRate(Model $target, string $fallback): string
    {
        $rate = DB::table('journals')->where('source_type', $target->getMorphClass())->where('source_id', $target->getKey())
            ->whereNull('reverses_journal_id')->whereNotNull('exchange_rate')->orderBy('id')->value('exchange_rate');

        return $rate === null ? $fallback : (string) $rate;
    }

    /** @return Model&Receivable */
    private function receivable(string $type, int $id): Model
    {
        $class = Relation::getMorphedModel($type) ?? $type;
        $model = class_exists($class) ? $class::query()->lockForUpdate()->find($id) : null;
        if (! $model instanceof Receivable || ! $model instanceof Model) {
            throw new DocumentException('An invoice on this receipt no longer exists.');
        }

        return $model;
    }

    private function assertAllocatable(Receivable $target, Customer $customer, string $currency, string $amount): void
    {
        if (! $target->receivableBy($customer) || $target->receivableCurrency() !== $currency) {
            throw new DocumentException("{$target->receivableLabel()} is not this customer's, or is in another currency.");
        }
        if (Decimal::compare($amount, $target->receivableBalance()) > 0) {
            throw new DocumentException("{$target->receivableLabel()} has only {$target->receivableBalance()} left to pay.");
        }
    }

    /**
     * Open invoices of a customer.
     *
     * @return Collection<int, Model&Receivable>
     */
    public function openFor(Customer $customer): Collection
    {
        return $this->receivables->openFor($customer);
    }
}
