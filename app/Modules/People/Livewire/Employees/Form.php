<?php

namespace App\Modules\People\Livewire\Employees;

use App\Modules\Core\Models\Lookup;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Livewire\WithCustomFields;
use App\Support\Regional\Regional;
use App\Support\Validation\Iban;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    use WithCustomFields;

    #[Locked]
    public ?Employee $employee = null;

    public string $code = '';

    public string $name = '';

    public string $father_name = '';

    /** @var array<string, string> the country pack's tax and identity numbers */
    public array $tax_ids = [];

    public string $phone = '';

    public string $address = '';

    public ?int $department_id = null;

    public ?int $designation_id = null;

    public string $employee_type = Employee::TYPE_SALARY;

    /** Team head: the contractor this wage employee works under (paid for their piece work). */
    public ?int $team_contractor_id = null;

    public ?string $join_date = null;

    public ?string $exit_date = null;

    public string $monthly_salary = '';

    public string $daily_rate = '';

    public ?int $payment_method_id = null;

    public string $bank_name = '';

    public string $bank_branch = '';

    public string $bank_account_title = '';

    public string $bank_account_number = '';

    public string $iban = '';

    public bool $is_active = true;

    public function customFieldEntity(): string
    {
        return 'employee';
    }

    public function mount(?Employee $employee = null): void
    {
        $this->mountCustomFields($employee?->exists ? $employee : null);
        if ($employee?->exists) {
            $this->employee = $employee;
            $this->tax_ids = array_map('strval', $employee->tax_ids ?? []);
            $this->team_contractor_id = $employee->team_contractor_id;
            $this->fill(array_map(fn ($v) => $v ?? '', $employee->only([
                'code', 'name', 'father_name', 'phone', 'address', 'employee_type',
                'bank_name', 'bank_branch', 'bank_account_title', 'bank_account_number', 'iban', 'is_active',
            ])));
            $this->department_id = $employee->department_id;
            $this->designation_id = $employee->designation_id;
            $this->payment_method_id = $employee->payment_method_id;
            $this->join_date = $employee->join_date->format('Y-m-d');
            $this->exit_date = $employee->exit_date?->format('Y-m-d');

            // Salary is only loaded for users allowed to see it.
            $this->monthly_salary = auth()->user()?->can('salary.view') ? (string) $employee->monthly_salary : '';
            $this->daily_rate = auth()->user()?->can('salary.view') ? (string) $employee->daily_rate : '';
        } else {
            $this->join_date = now()->format('Y-m-d');
        }
    }

    public function save(): void
    {
        $this->authorize($this->employee ? 'employees.edit' : 'employees.create');
        $this->validateCustomFields();
        $taxFields = regional()->pack()->taxIdFields('employee');
        [$taxRules, $taxMessages, $taxAttributes] = Regional::fieldValidation($taxFields, 'tax_ids', fn ($field) => Rule::unique('employees', 'tax_ids->'.$field->key)->ignore($this->employee?->id));
        $this->validate($taxRules, $taxMessages, $taxAttributes);

        $canSeeSalary = auth()->user()?->can('salary.view') ?? false;
        if ($this->employee_type !== Employee::TYPE_WAGE) {
            $this->team_contractor_id = null;   // the field is only shown for wage employees
        }

        $data = $this->validate([
            'code' => ['nullable', 'string', 'max:30', Rule::unique('employees', 'code')->ignore($this->employee?->id)],
            'name' => ['required', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'department_id' => ['nullable', Rule::exists('lookups', 'id')->where('type', 'department')],
            'designation_id' => ['nullable', Rule::exists('lookups', 'id')->where('type', 'designation')],
            'employee_type' => ['required', Rule::in(array_keys(Employee::TYPES))],
            // Only a wage (piece-rate) employee can work under a contractor; makers earn no commission.
            'team_contractor_id' => ['nullable', Rule::prohibitedIf($this->employee_type !== Employee::TYPE_WAGE),
                Rule::exists('contractors', 'id')->where('kind', 'contractor')->where('is_active', true)],
            'join_date' => ['required', 'date_format:Y-m-d'],
            'exit_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:join_date'],
            'monthly_salary' => $canSeeSalary && ! $this->rateLocked(SalaryRevision::MONTHLY)
                ? [Rule::requiredIf($this->employee_type === Employee::TYPE_SALARY), 'nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2']
                : ['nullable'],
            'daily_rate' => $canSeeSalary && ! $this->rateLocked(SalaryRevision::DAILY)
                ? [Rule::requiredIf($this->employee_type === Employee::TYPE_DAILY), 'nullable', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2']
                : ['nullable'],
            'payment_method_id' => ['nullable', Rule::exists('lookups', 'id')->where('type', 'payment_method')],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_branch' => ['nullable', 'string', 'max:100'],
            'bank_account_title' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'iban' => ['nullable', 'string', 'max:42', new Iban],
            'is_active' => ['boolean'],
        ]);

        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $data['iban'] = $data['iban'] === null ? null : Iban::normalise((string) $data['iban']);

        // Pay rates with a history change only through Salary history (P23); users
        // without salary.view never change them.
        $rates = [];
        foreach ([SalaryRevision::MONTHLY => 'monthly_salary', SalaryRevision::DAILY => 'daily_rate'] as $basis => $field) {
            if ($canSeeSalary && ! $this->rateLocked($basis) && $data[$field] !== null && Decimal::compare((string) $data[$field], '0') > 0
                && SalaryHistory::basisFor($data['employee_type']) === $basis) {
                $rates[$basis] = (string) $data[$field];
            }
            unset($data[$field]);
        }

        $employee = Atomic::save(function () use ($data, $taxFields, $rates) {
            $employee = $this->employee ?? new Employee;
            $employee->fill($data + ['tax_ids' => Regional::cleanFields($taxFields, $this->tax_ids)])->save();
            // The first rate starts on the joining date; one added later (e.g. after a type change) this month.
            foreach ($rates as $basis => $amount) {
                $from = $this->employee ? now()->startOfMonth()->max($employee->join_date) : $employee->join_date;
                app(SalaryHistory::class)->add($employee, $basis, $amount, $from, $this->employee ? 'Rate set on the employee form' : 'Starting rate');
            }

            return $employee;
        }, retry: $this->employee === null);

        $this->saveCustomFields($employee);
        session()->flash('toast', $this->employee ? 'Employee updated.' : "Employee {$employee->code} created.");
        $this->redirectRoute('people.employees.show', $employee, navigate: true);
    }

    /** A rate with a history is changed through Salary history on the employee page. */
    public function rateLocked(string $basis): bool
    {
        return $this->employee !== null && app(SalaryHistory::class)->hasHistory($this->employee, $basis);
    }

    public function render(): View
    {
        return view('people::livewire.employees.form', [
            'departments' => Lookup::options('department', $this->department_id),
            'designations' => Lookup::options('designation', $this->designation_id),
            'paymentMethods' => Lookup::options('payment_method', $this->payment_method_id),
            'types' => Employee::TYPES,
            'teamHeads' => Contractor::query()->where('kind', 'contractor')
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $this->team_contractor_id))->orderBy('name')->pluck('name', 'id'),
            'canSeeSalary' => auth()->user()?->can('salary.view') ?? false,
            'monthlyLocked' => $this->rateLocked(SalaryRevision::MONTHLY),
            'dailyLocked' => $this->rateLocked(SalaryRevision::DAILY),
        ])->title($this->employee ? 'Edit employee' : 'New employee');
    }
}
