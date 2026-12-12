<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\PayrollPolicy as PolicyModel;
use App\Modules\Payroll\Support\EditsPayrollRules;
use App\Modules\Payroll\Support\PayrollPolicy;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The company default payroll policy (specification, Module 11): employees
 * without a named policy (HR > Payroll Policies) are paid by these rules.
 * daily rate = monthly salary / day basis, hourly rate = daily rate / daily hours,
 * overtime = overtime hours × hourly rate × multiplier (salaried employees only;
 * wage employees are paid for the work they record).
 */
#[Title('Payroll settings')]
class Payroll extends Component
{
    use EditsPayrollRules;

    public function mount(): void
    {
        $this->fillRules(PayrollPolicy::companyDefault());
    }

    public function save(Settings $settings): void
    {
        $this->authorize('settings.edit');

        $data = $this->validate($this->payrollRuleValidation());
        $values = [];
        foreach ($this->ruleValues($data) as $column => $value) {
            $values['payroll.'.$column] = $value;
        }
        $settings->setMany($values);

        activity('settings')->event('updated')->withProperties(['attributes' => $data])->log('Changed payroll settings');
        $this->dispatch('toast', message: __('Payroll settings saved.'));
    }

    public function render(): View
    {
        return view('core::livewire.settings.payroll', ['policies' => PolicyModel::query()->count()]);
    }
}
