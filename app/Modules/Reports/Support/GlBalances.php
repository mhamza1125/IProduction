<?php

namespace App\Modules\Reports\Support;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\AccountTree;
use App\Support\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Account balances for the financial statements, read from posted journal lines in one currency.
 */
final class GlBalances
{
    /**
     * Debits, credits and net (debits − credits) per account for lines in [from, to].
     *
     * @return array<int, array{debit: string, credit: string, net: string}>
     */
    public static function between(string $currency, ?string $from, ?string $to, bool $withClosing = true): array
    {
        return DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->where('l.currency_code', $currency)
            ->when($from !== null, fn ($q) => $q->where('l.line_date', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('l.line_date', '<=', $to))
            ->when(! $withClosing, fn ($q) => $q->where('j.is_closing', false))
            ->groupBy('l.gl_account_id')
            ->get(['l.gl_account_id', DB::raw('SUM(l.debit) as d'), DB::raw('SUM(l.credit) as c')])
            ->mapWithKeys(fn ($r) => [(int) $r->gl_account_id => [
                'debit' => Decimal::round((string) $r->d), 'credit' => Decimal::round((string) $r->c), 'net' => Decimal::sub((string) $r->d, (string) $r->c),
            ]])->all();
    }

    /** @return Collection<int, GlAccount> */
    public static function accounts(): Collection
    {
        return GlAccount::query()->orderBy('code')->get();
    }

    /**
     * Depth-first rows of the chart.
     *
     * @param  Collection<int, GlAccount>  $accounts
     * @return list<array{account: GlAccount, depth: int}>
     */
    public static function tree(Collection $accounts): array
    {
        return app(AccountTree::class)->ordered($accounts);
    }

    /** Ledger screen for one account (drill-down), between two dates. */
    public static function ledgerUrl(GlAccount $account, string $currency, ?string $from, ?string $to): string
    {
        return route('finance.ledgers', array_filter(['type' => 'gl', 'id' => $account->id, 'from' => $from, 'to' => $to, 'currency' => $currency]));
    }
}
