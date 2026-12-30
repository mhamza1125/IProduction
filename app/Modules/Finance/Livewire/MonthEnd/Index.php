<?php

namespace App\Modules\Finance\Livewire\MonthEnd;

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\CashClosing;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\YearClosing;
use App\Modules\Finance\Services\CashClosings;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MonthEnd;
use App\Modules\Finance\Services\YearEndClose;
use App\Support\Documents\DocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Month-end close: the checklist, the cash count and its second-person close, the year-end
 * close to Retained Earnings, and finally the period lock.
 */
#[Title('Month-end close')]
class Index extends Component
{
    /** Y-m of the month being closed (last month by default). */
    #[Url(except: '')]
    public string $month = '';

    /** @var array<int|string, string> cash counted, by money account id */
    public array $counted = [];

    public string $reason = '';

    public function mount(): void
    {
        if (preg_match('/^\d{4}-\d{2}$/', $this->month) !== 1) {
            $this->month = now()->subMonth()->format('Y-m');
        }
    }

    private function monthStart(): CarbonImmutable
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) === 1 ? CarbonImmutable::parse($this->month.'-01') : CarbonImmutable::now()->subMonth()->startOfMonth();
    }

    public function countCash(int $accountId, CashClosings $closings): void
    {
        $this->authorize('month_end.post');
        $account = MoneyAccount::query()->findOrFail($accountId);
        $this->run(fn () => $closings->count($account, $this->monthStart(), (string) ($this->counted[$accountId] ?? '')), __('Cash count saved. A second person closes it.'));
    }

    public function closeCash(int $closingId, CashClosings $closings): void
    {
        $this->authorize('month_end.approve');
        $this->run(fn () => $closings->close(CashClosing::query()->findOrFail($closingId)), __('Cash book closed.'));
    }

    public function reopenCash(int $closingId, CashClosings $closings): void
    {
        $this->authorize('month_end.override');
        $this->run(fn () => $closings->reopen(CashClosing::query()->findOrFail($closingId), $this->reason), __('Cash book reopened.'));
    }

    public function closeYear(YearEndClose $close): void
    {
        $this->authorize('month_end.post');
        $this->run(fn () => $close->close($this->monthStart(), $this->reason ?: null), __('Year closed to Retained Earnings.'));
    }

    public function reverseYear(int $closingId, YearEndClose $close): void
    {
        $this->authorize('month_end.override');
        $this->run(fn () => $close->reverse(YearClosing::query()->findOrFail($closingId), $this->reason), __('Year-end close reversed.'));
    }

    public function lockPeriod(MonthEnd $monthEnd): void
    {
        $this->authorize('period_lock.edit');
        $this->run(fn () => $monthEnd->lock($this->monthStart(), $this->reason), __('Period locked.'));
    }

    private function run(callable $action, string $message): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->reason = '';
        $this->dispatch('toast', message: $message);
    }

    public function render(MonthEnd $monthEnd, Ledgers $ledgers, YearEndClose $years): View
    {
        $start = $this->monthStart();
        $end = $start->endOfMonth();
        $cash = MoneyAccount::query()->where('is_active', true)->where('type', MoneyAccount::CASH)->orderBy('name')->get();
        $year = $years->yearOf($start);

        return view('finance::livewire.month-end.index', [
            'start' => $start,
            'checklist' => $monthEnd->checklist($start),
            'cash' => $cash->map(fn (MoneyAccount $a) => [
                'account' => $a,
                'book' => $ledgers->moneyBalance($a, $end),
                'closing' => CashClosing::query()->where('money_account_id', $a->id)->whereDate('period_end', $end)->first(),
            ]),
            'yearLabel' => app(FiscalYear::class)->label($start),
            'yearEnd' => $year['end'],
            'yearClosing' => YearClosing::query()->whereDate('year_end', $year['end'])->first(),
            'lockDate' => app(Settings::class)->get('period_lock.date'),
        ]);
    }
}
