<div>
    <x-page-header title="{{ __('Payroll policies') }}" description="{{ __('Sets of payroll rules for groups of employees. Employees without a policy are paid by the company default (Settings › Payroll). Posted payrolls keep the rules they were calculated with.') }}">
        @can('payroll_policies.create')
            <x-button wire:click="create" icon="plus">{{ __('New policy') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table empty="{{ __('No policies yet: everyone is paid by the company default.') }}">
            <x-slot:head>
                <x-table.th>{{ __('Name') }}</x-table.th>
                <x-table.th>{{ __('Day basis') }}</x-table.th>
                <x-table.th>{{ __('Late deduction') }}</x-table.th>
                <x-table.th>{{ __('Negative net') }}</x-table.th>
                <x-table.th align="right">{{ __('Employees') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($policies as $p)
                <tr wire:key="pp-{{ $p->id }}">
                    <x-table.td class="font-medium">{{ $p->name }}</x-table.td>
                    <x-table.td>{{ $p->day_basis === 'calendar' ? __('Calendar days') : $p->salary_day_basis.' '.__('days') }}</x-table.td>
                    <x-table.td>{{ __(\App\Modules\Payroll\Support\PayrollPolicy::LATE_METHODS[$p->late_method] ?? $p->late_method) }}</x-table.td>
                    <x-table.td>{{ __(\App\Modules\Payroll\Support\PayrollPolicy::NEGATIVE_NET[$p->negative_net] ?? $p->negative_net) }}</x-table.td>
                    <x-table.td align="right">{{ $p->employees_count }}</x-table.td>
                    <x-table.td><x-status :status="$p->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('payroll_policies.edit')
                            <x-button variant="ghost" size="sm" wire:click="edit({{ $p->id }})">{{ __('Edit') }}</x-button>
                        @endcan
                        @can('payroll_policies.delete')
                            <x-button variant="ghost" size="sm" wire:click="delete({{ $p->id }})" wire:confirm="{{ __('Delete :name?', ['name' => $p->name]) }}">{{ __('Delete') }}</x-button>
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
    </x-card>

    <x-modal wire:model="showForm" :title="$policyId ? __('Edit payroll policy') : __('New payroll policy')" max-width="2xl">
        <form wire:submit="save" id="policy-form" class="space-y-4">
<x-form-errors />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="{{ __('Name') }}" wire:model="name" required />
                <x-checkbox wire:model="is_active" label="{{ __('Active') }}" help="{{ __('Inactive policies cannot be given to employees.') }}" />
            </div>
            @include('payroll::partials.rules')
            <fieldset>
                <legend class="text-sm font-medium text-muted">{{ __('Employees paid by this policy') }}</legend>
                <div class="mt-2 grid max-h-60 gap-2 overflow-y-auto sm:grid-cols-2">
                    @foreach ($employees as $e)
                        <x-checkbox wire:model="employee_ids" value="{{ $e->id }}" label="{{ $e->name }}" help="{{ $e->code }} · {{ ucfirst($e->employee_type) }}" />
                    @endforeach
                </div>
            </fieldset>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            @canany(['payroll_policies.create', 'payroll_policies.edit'])
                <x-button type="submit" form="policy-form">{{ __('Save') }}</x-button>
            @endcanany
        </x-slot:footer>
    </x-modal>
</div>
