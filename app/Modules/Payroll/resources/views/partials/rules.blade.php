{{-- Payroll rule fields (EditsPayrollRules). --}}
<div class="grid gap-4 sm:grid-cols-2">
    <x-select label="{{ __('Day basis') }}" wire:model="day_basis" :options="\App\Modules\Payroll\Support\PayrollPolicy::DAY_BASIS" help="{{ __('Daily rate = monthly salary ÷ the days.') }}" />
    <x-input label="{{ __('Salary day basis') }}" type="number" min="1" max="31" wire:model="salary_day_basis" required help="{{ __('Used with fixed days. Default 30.') }}" />
    <x-input label="{{ __('Daily hours') }}" type="number" step="0.5" min="0.5" max="24" wire:model="daily_hours" required help="{{ __('Hourly rate = daily rate ÷ this. Default 8.') }}" />
    <x-input label="{{ __('Half-day fraction') }}" type="number" step="0.05" min="0" max="1" wire:model="half_day_fraction" required help="{{ __('Each half day deducts this many days (0 = not deducted).') }}" />
    <x-checkbox wire:model="deduct_unpaid_days" label="{{ __('Deduct unpaid leave days') }}" help="{{ __('Unpaid days × daily rate.') }}" class="sm:col-span-2" />
    <x-checkbox wire:model="deduct_late_hours" label="{{ __('Deduct for late arrival') }}" class="sm:col-span-2" />
    <x-checkbox wire:model="deduct_early_leave" label="{{ __('Deduct for early leaving (after the shift\'s early-leave grace), at the hourly rate') }}" class="sm:col-span-2" />
    <x-select label="{{ __('Late deduction method') }}" wire:model="late_method" :options="\App\Modules\Payroll\Support\PayrollPolicy::LATE_METHODS" />
    <x-input label="{{ __('Grace minutes per late arrival') }}" type="number" min="0" max="240" wire:model="late_grace_minutes" required help="{{ __('Hourly method: not deducted for each arrival.') }}" />
    <x-input label="{{ __('Late arrivals per day deducted') }}" type="number" min="1" max="31" wire:model="lates_per_day" required help="{{ __('Days method: e.g. 3 late arrivals = 1 day.') }}" />
    <x-input label="{{ __('Overtime multiplier') }}" type="number" step="0.05" min="0" max="5" wire:model="overtime_multiplier" required help="{{ __('Overtime = hours × hourly rate × this (0 = not paid). Salaried and daily-wage employees.') }}" />
    <x-input label="{{ __('Rest-day overtime multiplier') }}" type="number" step="0.05" min="0" max="5" wire:model="rest_day_multiplier" required />
    <x-input label="{{ __('Holiday overtime multiplier') }}" type="number" step="0.05" min="0" max="5" wire:model="holiday_multiplier" required />
    <x-select label="{{ __('Net pay rounding') }}" wire:model="net_rounding" :options="\App\Modules\Payroll\Support\PayrollPolicy::ROUNDING" />
    <x-select label="{{ __('Negative net pay') }}" wire:model="negative_net" :options="\App\Modules\Payroll\Support\PayrollPolicy::NEGATIVE_NET" />
    <x-select label="{{ __('Loan and advance order') }}" wire:model="loan_priority" :options="\App\Modules\Payroll\Support\PayrollPolicy::LOAN_PRIORITY" class="sm:col-span-2" />
    <x-select label="{{ __('Pay change in the middle of a month') }}" wire:model="increase_timing" :options="\App\Modules\People\Services\SalaryHistory::TIMING" class="sm:col-span-2" help="{{ __('When a salary or daily rate change is dated after the 1st.') }}" />
</div>
