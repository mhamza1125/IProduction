<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentCatalog;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The month-end checklist (what an accountant ticks before closing a month), ending by moving
 * the period lock to the month's last day.
 */
class MonthEnd
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<array{key: string, label: string, ok: bool, detail: string, url: string|null}>
     */
    public function checklist(CarbonInterface $month): array
    {
        $start = CarbonImmutable::instance($month)->startOfMonth();
        $end = $start->endOfMonth();
        $items = [];

        $unposted = $this->unposted($start, $end);
        $items[] = ['key' => 'documents', 'label' => __('Documents dated in the month are posted or cancelled'), 'ok' => $unposted === 0,
            'detail' => $unposted === 0 ? __('Nothing left in draft or approved.') : trans_choice(':count document is still draft or approved.|:count documents are still draft or approved.', $unposted, ['count' => $unposted]),
            'url' => route('core.inbox')];

        foreach (MoneyAccount::query()->where('is_active', true)->orderBy('name')->get() as $account) {
            if ($account->type === MoneyAccount::CASH) {
                $closed = CashClosing::query()->where('money_account_id', $account->id)->whereDate('period_end', $end)->where('status', 'closed')->exists();
                $items[] = ['key' => 'cash:'.$account->id, 'label' => __('Cash counted and closed: :account', ['account' => $account->name]), 'ok' => $closed,
                    'detail' => $closed ? __('Closed.') : __('Count the cash below; a second person closes it.'), 'url' => null];
            } elseif (! app(Cheques::class)->isInHandAccount($account)) {
                $reconciled = DB::table('bank_reconciliations')->where('money_account_id', $account->id)->where('status', 'finalized')->whereDate('reconciliation_date', '>=', $end)->exists();
                $hasLines = DB::table('journal_lines')->where('money_account_id', $account->id)->where('line_date', '<=', $end->toDateString())->exists();
                $items[] = ['key' => 'bank:'.$account->id, 'label' => __('Bank reconciled: :account', ['account' => $account->name]), 'ok' => $reconciled || ! $hasLines,
                    'detail' => $reconciled ? __('Finalized.') : ($hasLines ? __('Reconcile it to the month-end statement.') : __('No movements yet.')), 'url' => route('finance.bank-reconciliation')];
            }
        }

        $due = app(Depreciation::class)->due($start)->count();
        $items[] = ['key' => 'depreciation', 'label' => __('Depreciation posted'), 'ok' => $due === 0,
            'detail' => $due === 0 ? __('Nothing due.') : trans_choice(':count asset still needs depreciation for the month.|:count assets still need depreciation for the month.', $due, ['count' => $due]),
            'url' => route('finance.assets.index')];

        if (app(ExchangeRates::class)->enabled()) {
            $foreign = DB::table('journal_lines')->where('currency_code', '!=', base_currency())->where('line_date', '<=', $end->toDateString())->exists();
            $revalued = DB::table('journals')->whereDate('journal_date', $end)->where('description', 'like', 'Unrealized exchange revaluation%')->exists();
            $items[] = ['key' => 'fx', 'label' => __('Foreign currency balances revalued at the month-end rate'), 'ok' => $revalued || ! $foreign,
                'detail' => $revalued ? __('Done.') : ($foreign ? __('Run the revaluation (Finance Setup › Exchange rates).') : __('No foreign balances.')), 'url' => route('finance.exchange-rates')];
        }

        if (modules()->enabled('payroll') && DB::table('employees')->where('is_active', true)->exists()) {
            $posted = DB::table('payroll_runs')->whereDate('month', $start)->whereNotNull('posted_at')->exists();
            $items[] = ['key' => 'payroll', 'label' => __('Payroll for the month posted'), 'ok' => $posted,
                'detail' => $posted ? __('Posted.') : __('No posted payroll for the month yet.'), 'url' => route('payroll.runs.index')];
        }

        $balanced = $this->balanced($end);
        $items[] = ['key' => 'trial_balance', 'label' => __('Trial balance agrees'), 'ok' => $balanced, 'detail' => $balanced ? __('Debits equal credits in every currency.') : __('Debits and credits differ; contact support.'),
            'url' => route('reports.show', ['key' => 'trial-balance', 'to' => $end->toDateString()])];

        return $items;
    }

    /** Moves the period lock to the month's last day (never backwards). */
    public function lock(CarbonInterface $month, string $reason): CarbonImmutable
    {
        if (trim($reason) === '') {
            throw new DocumentException('Give a reason for locking the period.');
        }
        $end = CarbonImmutable::instance($month)->endOfMonth()->startOfDay();
        if ($end->isAfter(now())) {
            throw new DocumentException('A month can be locked once it has ended.');
        }
        $current = $this->settings->get('period_lock.date');
        if ($current !== null && CarbonImmutable::parse((string) $current)->greaterThanOrEqualTo($end)) {
            throw new DocumentException('The period is already locked up to '.CarbonImmutable::parse((string) $current)->format('d-m-Y').'.');
        }
        $this->settings->setMany(['period_lock.date' => $end->toDateString(), 'period_lock.reason' => $reason]);
        activity('period_lock')->event('updated')
            ->withProperties(['old' => ['date' => $current], 'attributes' => ['date' => $end->toDateString()], 'reason' => $reason])
            ->log('Locked the period at month end');

        return $end;
    }

    private function unposted(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $count = 0;
        foreach (app(DocumentCatalog::class)->classes() as $class) {
            $model = new $class;
            if (! DB::getSchemaBuilder()->hasColumn($model->getTable(), 'posted_at')) {
                continue;
            }
            $class::query()->whereIn('status', [DocumentStatus::DRAFT, DocumentStatus::APPROVED])->whereNull('posted_at')
                ->lazyById(500)->each(function ($doc) use (&$count, $start, $end) {
                    if ($doc->documentDate()->between($start, $end->endOfDay())) {
                        $count++;
                    }
                });
        }

        return $count;
    }

    private function balanced(CarbonImmutable $end): bool
    {
        return DB::table('journal_lines')->where('line_date', '<=', $end->toDateString())->groupBy('currency_code')
            ->get([DB::raw('SUM(debit) AS d'), DB::raw('SUM(credit) AS c')])
            ->every(fn ($r) => Decimal::compare((string) $r->d, (string) $r->c) === 0);
    }
}
