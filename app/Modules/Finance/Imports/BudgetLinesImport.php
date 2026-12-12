<?php

namespace App\Modules\Finance\Imports;

use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\BudgetLine;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\Budgets;
use App\Support\Imports\BaseImportType;

/**
 * Budget lines from a spreadsheet (X6), checked with the import dry run:
 * one row per budget, account and optional dimension values, with an amount
 * for each month of the fiscal year (m01 = first month). An existing row
 * for the same budget, account and dimensions is replaced.
 */
class BudgetLinesImport extends BaseImportType
{
    public function key(): string
    {
        return 'budget_lines';
    }

    public function label(): string
    {
        return 'Budget lines';
    }

    public function permission(): string
    {
        return 'budgets.edit';
    }

    public function module(): string
    {
        return 'finance';
    }

    public function columns(): array
    {
        $months = [];
        foreach (BudgetLine::MONTHS as $i => $m) {
            $months[$m] = 'Amount for month '.($i + 1).' of the fiscal year';
        }

        return ['budget' => 'Budget code (Finance › Budgets)', 'account' => 'GL account code', 'dimension1' => 'Dimension 1 value code (optional)',
            'dimension2' => 'Dimension 2 value code (optional)'] + $months;
    }

    public function required(): array
    {
        return ['budget', 'account'];
    }

    public function example(): array
    {
        return ['budget' => 'FY27-ORIGINAL', 'account' => '6100', 'dimension1' => '', 'dimension2' => ''] + array_fill_keys(BudgetLine::MONTHS, '50000');
    }

    public function code(array $row): string
    {
        return implode(' / ', array_filter([trim((string) ($row['budget'] ?? '')), trim((string) ($row['account'] ?? '')),
            trim((string) ($row['dimension1'] ?? '')), trim((string) ($row['dimension2'] ?? ''))], fn ($v) => $v !== ''));
    }

    public function validate(array $row, array $seen): array
    {
        $errors = [];
        foreach ($this->required() as $col) {
            if (trim((string) ($row[$col] ?? '')) === '') {
                $errors[$col] = (string) __('Required.');
            }
        }
        if (isset($seen[mb_strtolower($this->code($row))])) {
            $errors['account'] = (string) __('This budget, account and dimensions are in the file twice.');
        }
        if (! isset($errors['budget']) && $this->budget($row) === null) {
            $errors['budget'] = (string) __('No budget with this code.');
        }
        $account = $this->account($row);
        if (! isset($errors['account']) && $account === null) {
            $errors['account'] = (string) __('No active account with this code.');
        } elseif ($account && GlAccount::query()->where('parent_id', $account->id)->exists()) {
            $errors['account'] = (string) __('A group account; budget its accounts instead.');
        }
        foreach ([1, 2] as $slot) {
            if (trim((string) ($row["dimension{$slot}"] ?? '')) !== '' && $this->dimension($row, $slot) === null) {
                $errors["dimension{$slot}"] = (string) __('No value with this code in dimension :n.', ['n' => $slot]);
            }
        }
        $this->numbers($row, $errors, BudgetLine::MONTHS);

        return $errors;
    }

    public function exists(array $row): bool
    {
        $budget = $this->budget($row);
        $account = $this->account($row);

        return $budget && $account && $budget->lines()->where('line_key', BudgetLine::key($account->id, $this->dimension($row, 1), $this->dimension($row, 2)))->exists();
    }

    public function save(array $row): void
    {
        $budget = $this->budget($row);
        $account = $this->account($row);
        if ($budget && $account) {
            app(Budgets::class)->saveLine($budget, $account->id, $this->dimension($row, 1), $this->dimension($row, 2), array_intersect_key($row, array_flip(BudgetLine::MONTHS)));
        }
    }

    /** @param  array<string, string|null>  $row */
    private function budget(array $row): ?Budget
    {
        return Budget::query()->where('code', trim((string) ($row['budget'] ?? '')))->first();
    }

    /** @param  array<string, string|null>  $row */
    private function account(array $row): ?GlAccount
    {
        return GlAccount::query()->where('code', trim((string) ($row['account'] ?? '')))->where('is_active', true)->first();
    }

    /** @param  array<string, string|null>  $row */
    private function dimension(array $row, int $slot): ?int
    {
        $code = trim((string) ($row["dimension{$slot}"] ?? ''));

        return $code === '' ? null : DimensionValue::query()->where('code', $code)->whereHas('dimension', fn ($d) => $d->where('slot', $slot))->value('id');
    }
}
