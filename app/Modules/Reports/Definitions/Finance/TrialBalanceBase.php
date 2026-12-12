<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Trial balance of all currencies together in the base currency (P8, FX
 * accounting), with the transaction-currency balances alongside.
 */
class TrialBalanceBase extends Report
{
    public function key(): string
    {
        return 'trial-balance-base';
    }

    public function title(): string
    {
        return 'Trial balance (base currency)';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Every currency valued in the base currency (needs FX accounting), with the balance in each currency.';
    }

    public function permissions(): array
    {
        return ['ledgers.view'];
    }

    public function filters(): array
    {
        return [new Filter('to', 'As of', 'date', default: now()->toDateString())];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Code'), new Column('account', 'Account'), new Column('currency', 'Currency'),
            new Column('balance', 'Balance in currency', 'money', 'currency'),
            new Column('debit', 'Base debit', 'money', total: true), new Column('credit', 'Base credit', 'money', total: true),
        ];
    }

    public function note(): ?string
    {
        return app(ExchangeRates::class)->enabled() ? null : 'FX accounting is off: lines posted while it is off have no base amount.';
    }

    protected function build(array $filters): iterable
    {
        $rows = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
            ->where('l.line_date', '<=', $this->to($filters)?->toDateString() ?? now()->toDateString())
            ->groupBy('a.id', 'a.code', 'a.name', 'l.currency_code')->orderBy('a.code')->orderBy('l.currency_code')
            ->get(['a.code', 'a.name', 'l.currency_code', DB::raw('SUM(l.debit - l.credit) as balance'), DB::raw('SUM(COALESCE(l.base_debit, 0) - COALESCE(l.base_credit, 0)) as base')]);

        foreach ($rows as $r) {
            $base = Decimal::round((string) $r->base);
            if (Decimal::isZero($base) && Decimal::isZero((string) $r->balance)) {
                continue;
            }
            yield ['code' => $r->code, 'account' => $r->name, 'currency' => $r->currency_code, 'balance' => (string) $r->balance,
                'debit' => Decimal::isNegative($base) ? null : $base, 'credit' => Decimal::isNegative($base) ? ltrim($base, '-') : null];
        }
    }
}
