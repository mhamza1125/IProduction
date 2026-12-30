<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\BudgetLine;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Budgets (X6): versions per fiscal year (one active), monthly amounts per
 * GL account and optional dimension values, and actuals from posted
 * journals in base currency for budget vs actual and the budget check.
 *
 * Signs: budgets are entered as positive amounts in the account's normal
 * direction (expenses and assets debit, income and liabilities credit), and
 * actuals are read the same way.
 */
class Budgets
{
    public function __construct(private readonly FiscalYear $fiscalYear) {}

    public function create(string $code, string $name, CarbonInterface $anyDateInYear, ?string $notes = null): Budget
    {
        $code = trim($code);
        if ($code === '' || Budget::query()->where('code', $code)->exists()) {
            throw new DocumentException('Give the budget a code not used yet.');
        }

        return Budget::query()->create(['code' => $code, 'name' => trim($name), 'year_start' => $this->fiscalYear->start($anyDateInYear)->toDateString(),
            'is_active' => ! Budget::query()->where('year_start', $this->fiscalYear->start($anyDateInYear)->toDateString())->exists(),
            'notes' => $notes, 'created_by' => auth()->id()]);
    }

    /** A new version from an existing one (lines copied, not active). */
    public function copy(Budget $budget, string $code, string $name): Budget
    {
        return DB::transaction(function () use ($budget, $code, $name) {
            $copy = $this->create($code, $name, $budget->year_start);
            $copy->forceFill(['is_active' => false])->save();
            foreach ($budget->lines()->get() as $line) {
                $copy->lines()->create($line->only(['gl_account_id', 'dimension1_id', 'dimension2_id', 'line_key', ...BudgetLine::MONTHS]));
            }

            return $copy;
        });
    }

    /** Makes this version the active one for its fiscal year. */
    public function activate(Budget $budget): void
    {
        DB::transaction(function () use ($budget) {
            Budget::query()->where('year_start', $budget->year_start->toDateString())->whereKeyNot($budget->id)->where('is_active', true)->get()
                ->each(fn (Budget $b) => $b->update(['is_active' => false]));
            $budget->update(['is_active' => true]);
        });
    }

    public function active(CarbonInterface $date): ?Budget
    {
        return Budget::query()->where('year_start', $this->fiscalYear->start($date)->toDateString())->where('is_active', true)->first();
    }

    /**
     * Creates or updates one line. $months: m01..m12 => amount.
     *
     * @param  array<string, string|null>  $months
     */
    public function saveLine(Budget $budget, int $accountId, ?int $dimension1, ?int $dimension2, array $months): BudgetLine
    {
        $account = GlAccount::query()->whereKey($accountId)->where('is_active', true)->first() ?? throw new DocumentException('Choose an active account.');
        if (GlAccount::query()->where('parent_id', $account->id)->exists()) {
            throw new DocumentException("{$account->code} is a group account; budget its accounts instead.");
        }
        foreach ([1 => $dimension1, 2 => $dimension2] as $slot => $value) {
            if ($value !== null && ! DimensionValue::query()->whereKey($value)->whereHas('dimension', fn ($d) => $d->where('slot', $slot))->exists()) {
                throw new DocumentException("Choose a value of dimension {$slot}.");
            }
        }
        $values = [];
        foreach (BudgetLine::MONTHS as $m) {
            $amount = trim((string) ($months[$m] ?? ''));
            if ($amount !== '' && (! is_numeric($amount) || Decimal::isNegative($amount) || Decimal::compare($amount, '9999999999999999') > 0)) {
                throw new DocumentException('Budget amounts are zero or more.');
            }
            $values[$m] = $amount === '' ? '0' : Decimal::round($amount, 2);
        }

        return BudgetLine::query()->updateOrCreate(
            ['budget_id' => $budget->id, 'line_key' => BudgetLine::key($account->id, $dimension1, $dimension2)],
            ['gl_account_id' => $account->id, 'dimension1_id' => $dimension1, 'dimension2_id' => $dimension2] + $values,
        );
    }

    /** 1-based month of the fiscal year that $date falls in. */
    public function monthIndex(Budget $budget, CarbonInterface $date): int
    {
        $start = CarbonImmutable::instance($budget->year_start)->startOfMonth();

        return (int) $start->diffInMonths(CarbonImmutable::instance($date)->startOfMonth()) + 1;
    }

    /**
     * Actual movement of an account in base currency between two dates, in its
     * normal direction, optionally for dimension values.
     */
    public function actual(GlAccount $account, CarbonInterface $from, CarbonInterface $to, ?int $dimension1 = null, ?int $dimension2 = null): string
    {
        $row = DB::table('journal_lines')->where('gl_account_id', $account->id)->where('currency_code', base_currency())
            ->whereBetween('line_date', [$from->toDateString(), $to->toDateString()])
            ->when($dimension1, fn ($q, $d) => $q->where('dimension1_id', $d))->when($dimension2, fn ($q, $d) => $q->where('dimension2_id', $d))
            ->selectRaw('coalesce(sum(debit), 0) as d, coalesce(sum(credit), 0) as c')->first();

        return self::normal($account->type, (string) $row?->d, (string) $row?->c);
    }

    /**
     * Actual per account (and dimension values when grouped) per month of the year, for budget vs actual.
     *
     * @return array<string, array<int, string>> line key => month index => amount
     */
    public function actualsByMonth(Budget $budget, ?int $dimension1 = null, ?int $dimension2 = null, bool $byDimension = false): array
    {
        $start = CarbonImmutable::instance($budget->year_start);
        $rows = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')
            ->whereNotExists(fn ($q) => $q->from('journals as jc')->whereColumn('jc.id', 'l.journal_id')->where('jc.is_closing', true)) // year-end closing entries
            ->where('l.currency_code', base_currency())->whereBetween('l.line_date', [$start->toDateString(), $start->addYear()->subDay()->toDateString()])
            ->when($dimension1, fn ($q, $d) => $q->where('l.dimension1_id', $d))->when($dimension2, fn ($q, $d) => $q->where('l.dimension2_id', $d))
            ->groupBy('l.gl_account_id', 'a.type', DB::raw('year(l.line_date)'), DB::raw('month(l.line_date)'))
            ->when($byDimension, fn ($q) => $q->groupBy('l.dimension1_id', 'l.dimension2_id'))
            ->get(array_merge(['l.gl_account_id', 'a.type', DB::raw('year(l.line_date) as y'), DB::raw('month(l.line_date) as m'), DB::raw('sum(l.debit) as d'), DB::raw('sum(l.credit) as c')],
                $byDimension ? ['l.dimension1_id', 'l.dimension2_id'] : []));
        $out = [];
        foreach ($rows as $r) {
            $index = (int) $start->startOfMonth()->diffInMonths(CarbonImmutable::create((int) $r->y, (int) $r->m, 1)) + 1;
            $key = $byDimension ? BudgetLine::key((int) $r->gl_account_id, $r->dimension1_id ? (int) $r->dimension1_id : null, $r->dimension2_id ? (int) $r->dimension2_id : null) : (string) $r->gl_account_id;
            $out[$key][$index] = Decimal::add($out[$key][$index] ?? '0', self::normal((string) $r->type, (string) $r->d, (string) $r->c));
        }

        return $out;
    }

    public static function normal(string $type, string $debit, string $credit): string
    {
        return in_array($type, GlAccount::DEBIT_NORMAL, true) ? Decimal::sub($debit, $credit) : Decimal::sub($credit, $debit);
    }

    /**
     * Budget vs actual for one account to the end of the month of $date, plus
     * $amount: null when the active budget has no line for the account.
     *
     * @return array{budget: string, actual: string, after: string, over: string}|null
     */
    public function headroom(GlAccount $account, CarbonInterface $date, string $amount, ?int $dimension1 = null, ?int $dimension2 = null): ?array
    {
        $budget = $this->active($date);
        if ($budget === null) {
            return null;
        }
        $lines = $budget->lines()->where('gl_account_id', $account->id)
            ->when($dimension1, fn ($q, $d) => $q->where('dimension1_id', $d))->when($dimension2, fn ($q, $d) => $q->where('dimension2_id', $d))->get();
        if ($lines->isEmpty()) {
            return null;
        }
        $to = $this->monthIndex($budget, $date);
        $budgeted = Decimal::sum($lines->map(fn (BudgetLine $l) => $l->sumMonths(1, $to)));
        $actual = $this->actual($account, $budget->year_start, CarbonImmutable::instance($date)->endOfMonth(), $dimension1, $dimension2);
        $after = Decimal::add($actual, $amount);
        $over = Decimal::sub($after, $budgeted);

        return ['budget' => $budgeted, 'actual' => $actual, 'after' => $after, 'over' => Decimal::compare($over, '0') > 0 ? $over : '0.00'];
    }
}
