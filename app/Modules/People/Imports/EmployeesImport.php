<?php

namespace App\Modules\People\Imports;

use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Decimal;
use App\Support\Imports\BaseImportType;
use Carbon\Carbon;

class EmployeesImport extends BaseImportType
{
    public function key(): string
    {
        return 'employees';
    }

    public function label(): string
    {
        return 'Employees';
    }

    public function permission(): string
    {
        return 'employees.create';
    }

    public function module(): string
    {
        return 'people';
    }

    public function customFieldEntity(): ?string
    {
        return 'employee';
    }

    public function columns(): array
    {
        return ['code' => 'Employee code (matches existing employees)', 'name' => 'Name', 'type' => 'salary, daily or wage', 'monthly_salary' => 'Monthly salary (salary employees)',
            'daily_rate' => 'Daily rate (daily-wage employees). Rates of employees with a pay history are not changed: use Salary history',
            'father_name' => 'Father\'s name', 'phone' => 'Phone', 'address' => 'Address', 'join_date' => 'Joining date YYYY-MM-DD'];
    }

    public function required(): array
    {
        return ['code', 'name', 'type'];
    }

    public function example(): array
    {
        return ['code' => 'EMP-0100', 'name' => 'Muhammad Ali', 'type' => 'salary', 'monthly_salary' => '45000', 'daily_rate' => '', 'father_name' => '', 'phone' => '', 'address' => '', 'join_date' => '2024-03-01'];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen);
        $this->lengths($row, $errors, ['name' => 150, 'father_name' => 150, 'phone' => 50, 'address' => 1000]);
        $this->numbers($row, $errors, ['monthly_salary', 'daily_rate']);
        if (($row['type'] ?? '') !== '' && ! array_key_exists((string) $row['type'], Employee::TYPES)) {
            $errors['type'] = (string) __('One of: :list.', ['list' => implode(', ', array_keys(Employee::TYPES))]);
        }
        if (($row['type'] ?? '') === Employee::TYPE_SALARY && trim((string) ($row['monthly_salary'] ?? '')) === '') {
            $errors['monthly_salary'] = (string) __('Required for salary employees.');
        }
        if (($row['type'] ?? '') === Employee::TYPE_DAILY && trim((string) ($row['daily_rate'] ?? '')) === '') {
            $errors['daily_rate'] = (string) __('Required for daily-wage employees.');
        }
        if (($row['join_date'] ?? '') !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $row['join_date'])) {
            $errors['join_date'] = (string) __('Use YYYY-MM-DD.');
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Employee::query()->where('code', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $e = Employee::query()->firstOrNew(['code' => $this->code($row)]);
        $isNew = ! $e->exists;
        $e->fill(['name' => trim((string) $row['name']), 'employee_type' => $row['type'],
            'father_name' => $this->blankToNull($row['father_name'] ?? null), 'phone' => $this->blankToNull($row['phone'] ?? null), 'address' => $this->blankToNull($row['address'] ?? null),
            'join_date' => ($row['join_date'] ?? '') !== '' ? Carbon::parse((string) $row['join_date'])->format('Y-m-d') : $e->join_date]);
        if (! $e->exists) {
            $e->is_active = true;
        }
        $e->save();

        // Pay rates go into the pay history (P23): the first one from the joining date.
        $history = app(SalaryHistory::class);
        $basis = SalaryHistory::basisFor((string) $row['type']);
        $amount = $basis === SalaryRevision::MONTHLY ? $this->blankToNull($row['monthly_salary'] ?? null) : ($basis === SalaryRevision::DAILY ? $this->blankToNull($row['daily_rate'] ?? null) : null);
        if ($basis !== null && $amount !== null && Decimal::compare((string) $amount, '0') > 0 && ! $history->hasHistory($e, $basis)) {
            $history->add($e, $basis, (string) $amount, $isNew ? $e->join_date : now()->startOfMonth()->max($e->join_date), 'Imported');
        }
    }
}
