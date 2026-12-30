<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Carbon;

/**
 * Cash book (or bank book) of one cash or bank account: opening balance, receipts, payments
 * and closing balance, voucher by voucher or totalled by day or month. It is the account's
 * ledger, so it always agrees with the general ledger.
 */
class CashBook extends Report
{
    public function key(): string
    {
        return 'cash-book';
    }

    public function title(): string
    {
        return 'Cash book';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Opening balance, receipts, payments and closing balance of a cash or bank account, by voucher, day or month.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'bank_balance.view'];
    }

    public function filters(): array
    {
        $accounts = MoneyAccount::query()->orderByRaw("type = 'cash' desc")->orderBy('name')->get()
            ->mapWithKeys(fn (MoneyAccount $a) => [(string) $a->id => $a->name.' ('.$a->currency_code.')'])->all();

        return [
            new Filter('account', 'Cash or bank account', options: $accounts, default: (string) (MoneyAccount::query()->where('system_key', 'cash_book')->value('id') ?? array_key_first($accounts) ?? '')),
            ...$this->dateRange(),
            new Filter('view', 'Show', options: ['detail' => 'Each voucher', 'day' => 'Totals by day', 'month' => 'Totals by month'], default: 'detail'),
        ];
    }

    public function columns(): array
    {
        return [
            new Column('date', 'Date'), new Column('voucher', 'Voucher', linkKey: 'url'), new Column('narration', 'Narration'),
            new Column('receipts', 'Receipts', 'money', 'currency'), new Column('payments', 'Payments', 'money', 'currency'), new Column('balance', 'Balance', 'money', 'currency'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $account = MoneyAccount::query()->find((int) ($filters['account'] ?? 0));
        if ($account === null) {
            return [];
        }
        $from = $this->from($filters) ?? now()->startOfMonth();
        $to = $this->to($filters) ?? now()->endOfDay();
        $currency = $account->currency_code;
        $balance = app(Ledgers::class)->moneyBalance($account, $from->copy()->subDay());
        $rows = [['date' => '', 'voucher' => '', 'url' => null, 'narration' => 'Opening balance', 'receipts' => null, 'payments' => null, 'balance' => $balance, 'currency' => $currency]];

        $lines = JournalLine::query()->with('journal:id,number,voucher_number,description')->where('money_account_id', $account->id)
            ->whereBetween('line_date', [$from->toDateString(), $to->toDateString()])->orderBy('line_date')->orderBy('id')->get();
        $view = $filters['view'] ?? 'detail';
        $in = $out = '0';

        $groups = $view === 'detail' ? $lines->map(fn ($l) => collect([$l])) : $lines->groupBy(fn ($l) => Carbon::parse($l->line_date)->format($view === 'day' ? 'Y-m-d' : 'Y-m'));
        foreach ($groups as $key => $group) {
            $r = Decimal::sum($group->pluck('debit')->map(fn ($v) => (string) $v)->all());
            $p = Decimal::sum($group->pluck('credit')->map(fn ($v) => (string) $v)->all());
            $balance = Decimal::add($balance, Decimal::sub($r, $p));
            [$in, $out] = [Decimal::add($in, $r), Decimal::add($out, $p)];
            $first = $group->first();
            $rows[] = $view === 'detail'
                ? ['date' => Carbon::parse($first->line_date)->format('Y-m-d'), 'voucher' => $first->journal->voucher_number ?? $first->journal->number,
                    'url' => $first->journal->voucher_number ? route('finance.journals.print', $first->journal_id) : route('finance.journals.show', $first->journal_id),
                    'narration' => $first->memo ?: $first->journal->description, 'receipts' => Decimal::isZero($r) ? null : $r, 'payments' => Decimal::isZero($p) ? null : $p, 'balance' => $balance, 'currency' => $currency]
                : ['date' => (string) $key, 'voucher' => '', 'url' => null, 'narration' => $group->count().' vouchers', 'receipts' => $r, 'payments' => $p, 'balance' => $balance, 'currency' => $currency];
        }
        $rows[] = ['date' => '', 'voucher' => '', 'url' => null, 'narration' => 'Closing balance', 'receipts' => $in, 'payments' => $out, 'balance' => $balance, 'currency' => $currency];

        return $rows;
    }
}
