<div>
    <x-page-header :title="$employee ? 'Edit employee' : 'New employee'" :description="$employee?->code" />

    <form wire:submit="save" data-save-shortcut class="max-w-4xl space-y-6">
<x-form-errors />
        <x-card :title="__('Employee')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Code')" wire:model="code" :help="$employee ? null : 'Leave empty to number automatically.'" />
                <x-select :label="__('Employee type')" wire:model.live="employee_type" :options="$types" required :help="__('Salary: fixed monthly. Daily wage: daily rate × days present. Wage: paid for recorded piece work.')" />
                @if ($employee_type === 'wage')
                    <x-select :label="__('Team head (contractor)')" wire:model="team_contractor_id" :options="$teamHeads" placeholder="—"
                              :help="__('Works under this contractor: their piece work is paid to the contractor (rate plus the stage commission), not through payroll.')" />
                @endif
                <x-input :label="__('Name')" wire:model="name" required autofocus />
                <x-input :label="__('Father name')" wire:model="father_name" />
                @foreach (regional()->pack()->taxIdFields('employee') as $field)<x-input :label="$field->label" wire:model="tax_ids.{{ $field->key }}" :help="$field->help" wire:key="tax-{{ $field->key }}" />@endforeach
                <x-input :label="__('Phone')" wire:model="phone" />
                <x-textarea :label="__('Address')" wire:model="address" rows="2" class="sm:col-span-2" />
                <x-select :label="__('Department')" wire:model="department_id" :options="$departments" placeholder="—" />
                <x-select :label="__('Designation')" wire:model="designation_id" :options="$designations" placeholder="—" />
                <x-date-input :label="__('Join date')" wire:model="join_date" required />
                <x-date-input :label="__('Exit date')" wire:model="exit_date" />
            </div>
                    <x-custom-fields.inputs entity="employee" class="mt-4" />
</x-card>

        <x-card :title="__('Pay')">
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($canSeeSalary)
                    @if ($employee_type === 'daily')
                        <x-input :label="__('Daily rate').' ('.base_currency().')'" type="number" step="0.01" min="0" wire:model="daily_rate" :disabled="$dailyLocked"
                                 :required="! $dailyLocked" :help="$dailyLocked ? __('Change it with Salary history on the employee page (keeps the effective dates).') : __('Paid for each day present in attendance.')" />
                    @elseif ($employee_type === 'salary')
                        <x-input :label="__('Monthly salary').' ('.base_currency().')'" type="number" step="0.01" min="0" wire:model="monthly_salary" :disabled="$monthlyLocked"
                                 :required="! $monthlyLocked" :help="$monthlyLocked ? __('Change it with Salary history on the employee page (keeps the effective dates).') : null" />
                    @endif
                @endif
                <x-select :label="__('Payment method')" wire:model="payment_method_id" :options="$paymentMethods" placeholder="—" />
                <x-input :label="__('Bank name')" wire:model="bank_name" />
                <x-input :label="__('Account title')" wire:model="bank_account_title" />
                <x-input :label="__('Account number')" wire:model="bank_account_number" />
                <x-input :label="__('Branch')" wire:model="bank_branch" />
                <x-input :label="__('IBAN')" wire:model="iban" :help="__('Checked for the right length and check digits.')" />
            </div>
        </x-card>

        <x-card>
            <x-checkbox wire:model="is_active" :label="__('Active')" />
            <x-slot:footer>
                <x-button variant="secondary" :href="$employee ? route('people.employees.show', $employee) : route('people.employees.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
