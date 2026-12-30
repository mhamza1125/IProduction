<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A journal being built. Posting rules use it like:
 *
 *   $entry = new JournalEntry($date, base_currency(), 'GRN-26-0001 goods received', $grn);
 *   $entry->debit('inventory', '15000.00');
 *   $entry->credit('accounts_payable', '15000.00', ledgerable: $vendor);
 *   app(JournalPoster::class)->post($entry);
 *
 * Accounts are given as system keys ("inventory"), GlAccount models, or a
 * MoneyAccount (its own GL account; the line is tagged with the money account).
 *
 * FX accounting (P8, when switched on): every line also gets a base-currency
 * amount = amount × the journal's rate (the rate on its date, or withRate()).
 * A line may carry its own base amount (`base:`), e.g. receivables relieved at
 * the invoice's rate; the difference then goes to realizeTo() (exchange gain or
 * loss). baseOnly() lines move base-currency value without a currency amount
 * (revaluation).
 */
final class JournalEntry
{
    /** @var list<array{account: string|GlAccount|MoneyAccount, debit: string, credit: string, ledgerable: Model|null, memo: string|null, base?: string|null, base_only?: bool, dims?: array{0: int|null, 1: int|null}}> */
    public array $lines = [];

    /** Base-currency units per 1 unit of the journal currency; NULL = the rate on the date. */
    public ?string $rate = null;

    /** Account (system key) that takes any base-currency difference: realized exchange gain or loss. */
    public ?string $fxAccount = null;

    /** @var array{0: int|null, 1: int|null} default dimension values for every line (P11) */
    public array $dimensions = [null, null];

    public function withDimensions(?int $dimension1, ?int $dimension2): self
    {
        $this->dimensions = [$dimension1, $dimension2];

        return $this;
    }

    /** Dimension values for the line added last (overrides the entry's defaults). */
    public function dims(?int $dimension1, ?int $dimension2): self
    {
        $last = array_key_last($this->lines);
        if ($last !== null) {
            $this->lines[$last]['dims'] = [$dimension1, $dimension2];
        }

        return $this;
    }

    /**
     * Lets this journal take a cash or bank account below zero. Only for entries that record
     * what the bank already did (a bounced cheque, a bank statement line); payments never use it.
     */
    public bool $allowOverdraft = false;

    /** Voucher type (CPV, BPV, CRV, BRV, CV, JV) when not derived from the lines, and a number to share. */
    public ?string $voucherType = null;

    public ?string $voucherNumber = null;

    /** A year-end closing entry (left out of the profit and loss). */
    public bool $closing = false;

    /** Posts as this voucher type, optionally under a number already given (the second journal of a conversion). */
    public function asVoucher(string $type, ?string $number = null): self
    {
        $this->voucherType = $type;
        $this->voucherNumber = $number;

        return $this;
    }

    public function allowOverdraft(): self
    {
        $this->allowOverdraft = true;

        return $this;
    }

    public function withRate(?string $rate): self
    {
        $this->rate = $rate === null || $rate === '' ? null : $rate;

        return $this;
    }

    public function realizeTo(string $systemKey): self
    {
        $this->fxAccount = $systemKey;

        return $this;
    }

    /**
     * A line with a base-currency amount only (positive = debit, negative = credit).
     */
    public function baseOnly(string|GlAccount|MoneyAccount $account, string $baseAmount, ?Model $ledgerable = null, ?string $memo = null): self
    {
        $this->lines[] = ['account' => $account, 'debit' => '0', 'credit' => '0', 'ledgerable' => $ledgerable, 'memo' => $memo, 'base' => $baseAmount, 'base_only' => true];

        return $this;
    }

    public function __construct(
        public readonly CarbonInterface $date,
        public readonly string $currency,
        public readonly string $description,
        public readonly ?Model $source = null,
    ) {}

    public function debit(string|GlAccount|MoneyAccount $account, string $amount, ?Model $ledgerable = null, ?string $memo = null, ?string $base = null): self
    {
        $this->lines[] = ['account' => $account, 'debit' => $amount, 'credit' => '0', 'ledgerable' => $ledgerable, 'memo' => $memo, 'base' => $base];

        return $this;
    }

    public function credit(string|GlAccount|MoneyAccount $account, string $amount, ?Model $ledgerable = null, ?string $memo = null, ?string $base = null): self
    {
        $this->lines[] = ['account' => $account, 'debit' => '0', 'credit' => $amount, 'ledgerable' => $ledgerable, 'memo' => $memo, 'base' => $base];

        return $this;
    }
}
