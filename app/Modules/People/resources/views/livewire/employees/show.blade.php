<x-people::profile :record="$employee" resource="employees" :subtitle="\App\Modules\People\Models\Employee::TYPES[$employee->employee_type] ?? null"
                   :edit-route="route('people.employees.edit', $employee)" :index-route="route('people.employees.index')">
    <x-slot:details>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <x-people::detail :label="__('Code')" :value="$employee->code" />
            <x-people::detail :label="__('Father name')" :value="$employee->father_name" />
            @foreach (regional()->pack()->taxIdFields('employee') as $field)<x-people::detail :label="$field->label" :value="$employee->tax_ids[$field->key] ?? null" />@endforeach
            <x-people::detail :label="__('Phone')" :value="$employee->phone" />
            <x-people::detail :label="__('Department')" :value="$employee->department?->name" />
            <x-people::detail :label="__('Designation')" :value="$employee->designation?->name" />
            <x-people::detail :label="__('Type')" :value="\App\Modules\People\Models\Employee::TYPES[$employee->employee_type] ?? ''" />
            @if ($employee->teamContractor)
                <x-people::detail :label="__('Team head (contractor)')" :value="$employee->teamContractor->name" />
            @endif
            <x-people::detail :label="__('Join date')" :value="\App\Support\Format::date($employee->join_date)" />
            <x-people::detail :label="__('Exit date')" :value="\App\Support\Format::date($employee->exit_date)" />
            @can('salary.view')
                @if ($employee->employee_type === 'daily')
                    <x-people::detail :label="__('Daily rate')" :value="\App\Support\Format::money($employee->daily_rate, base_currency())" />
                @elseif ($employee->employee_type === 'salary')
                    <x-people::detail :label="__('Monthly salary')" :value="\App\Support\Format::money($employee->monthly_salary, base_currency())" />
                @endif
            @endcan
            <x-people::detail :label="__('Payment method')" :value="$employee->paymentMethod?->name" />
            <x-people::detail :label="__('Bank')" :value="collect([$employee->bank_name, $employee->bank_branch, $employee->bank_account_title, $employee->bank_account_number, $employee->iban])->filter()->implode(' · ')" class="sm:col-span-2" />
            <x-people::detail :label="__('Address')" :value="$employee->address" class="sm:col-span-2 lg:col-span-3" />
        <x-custom-fields.details :model="$employee" /></dl>
    </x-slot:details>

    @can('salary.view')
        <livewire:people::employees.salary-history-panel :employee="$employee" :key="'pay-'.$employee->id" />
    @endcan
</x-people::profile>
