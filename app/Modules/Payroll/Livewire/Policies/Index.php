<?php

namespace App\Modules\Payroll\Livewire\Policies;

use App\Modules\Payroll\Models\PayrollPolicy as PolicyModel;
use App\Modules\Payroll\Services\PayrollPolicies;
use App\Modules\Payroll\Support\EditsPayrollRules;
use App\Modules\Payroll\Support\PayrollPolicy;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Named payroll policies (e.g. staff and factory workers) and the employees
 * paid by each. Employees without one use the company default (Settings › Payroll).
 */
#[Title('Payroll policies')]
class Index extends Component
{
    use EditsPayrollRules;

    public bool $showForm = false;

    #[Locked]
    public ?int $policyId = null;

    public string $name = '';

    public bool $is_active = true;

    /** @var list<int|string> */
    public array $employee_ids = [];

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('policyId', 'name', 'is_active', 'employee_ids');
        $this->fillRules(PayrollPolicy::companyDefault());
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $model = PolicyModel::query()->findOrFail($id);
        $this->resetValidation();
        $this->policyId = $model->id;
        $this->name = $model->name;
        $this->is_active = $model->is_active;
        $this->fillRules(PayrollPolicy::fromModel($model));
        $this->employee_ids = $model->employees()->pluck('employees.id')->all();
        $this->showForm = true;
    }

    public function save(PayrollPolicies $policies): void
    {
        $this->authorize($this->policyId ? 'payroll_policies.edit' : 'payroll_policies.create');
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('payroll_policies', 'name')->ignore($this->policyId)],
            'is_active' => ['boolean'],
            'employee_ids' => ['array'],
            'employee_ids.*' => ['integer', Rule::exists('employees', 'id')],
            ...$this->payrollRuleValidation(),
        ]);

        try {
            $policies->save($this->policyId ? PolicyModel::query()->findOrFail($this->policyId) : null,
                ['name' => $data['name'], 'is_active' => $data['is_active']] + $this->ruleValues($data),
                array_map('intval', $data['employee_ids']));
        } catch (DocumentException $e) {
            $this->addError('employee_ids', $e->getMessage());

            return;
        }
        $this->showForm = false;
        $this->dispatch('toast', message: __('Payroll policy saved.'));
    }

    public function delete(int $id, PayrollPolicies $policies): void
    {
        $this->authorize('payroll_policies.delete');
        try {
            $policies->delete(PolicyModel::query()->findOrFail($id));
            $this->dispatch('toast', message: __('Payroll policy deleted.'));
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render(): View
    {
        return view('payroll::livewire.policies.index', [
            'policies' => PolicyModel::query()->withCount('employees')->orderBy('name')->get(),
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'employee_type']),
        ]);
    }
}
