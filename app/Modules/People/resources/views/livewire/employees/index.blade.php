<div>
    <x-page-header :title="__('Employees')" :description="__('In-house staff. Salary employees are paid monthly; wage employees for recorded work.')">
        @can('employees.create')
            <x-button :href="route('people.employees.create')" icon="plus">{{ __('New employee') }}</x-button>
        @endcan
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search code, name, CNIC, phone…')" dates :export="auth()->user()->can('employees.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
                <option value="">{{ __('All') }}</option>
            </select>
            <select wire:model.live="type" aria-label="{{ __('Type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All types') }}</option>
                @foreach ($types as $key => $label) <option value="{{ $key }}">{{ $label }}</option> @endforeach
            </select>
            <select wire:model.live="department" aria-label="{{ __('Department') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All departments') }}</option>
                @foreach ($departments as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach
            </select>
            <x-custom-fields.filters entity="employee" />
        </x-table.toolbar>

        <x-table :empty="__('No employees found.')">
            <x-slot:head>
                <x-table.th sortable="code" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Code') }}</x-table.th>
                <x-table.th sortable="name" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Name') }}</x-table.th>
                <x-table.th sortable="employee_type" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Type') }}</x-table.th>
                <x-table.th>{{ __('Department') }}</x-table.th>
                <x-table.th>{{ __('Designation') }}</x-table.th>
                <x-table.th sortable="join_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Joined') }}</x-table.th>
                @can('salary.view') <x-table.th align="right">{{ __('Salary') }}</x-table.th> @endcan
                <x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="employee" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($employees))
            @foreach ($employees as $e)
                <tr wire:key="e-{{ $e->id }}" class="hover:bg-hover">
                    <x-table.td class="font-mono"><a href="{{ route('people.employees.show', $e) }}" wire:navigate class="text-link hover:underline">{{ $e->code }}</a></x-table.td>
                    <x-table.td class="font-medium">{{ $e->name }}</x-table.td>
                    <x-table.td>{{ $types[$e->employee_type] ?? $e->employee_type }}</x-table.td>
                    <x-table.td>{{ $e->department?->name }}</x-table.td>
                    <x-table.td>{{ $e->designation?->name }}</x-table.td>
                    <x-table.td class="whitespace-nowrap">@date($e->join_date)</x-table.td>
                    @can('salary.view') <x-table.td align="right">@money($e->monthly_salary)</x-table.td> @endcan
                    <x-table.td><x-status :status="$e->is_active ? 'active' : 'inactive'" /></x-table.td>
                <x-custom-fields.cells entity="employee" :model="$e" /></tr>
            @endforeach
        </x-table>
        @if ($employees->hasPages())
            <div class="border-t border-line px-4 py-3">{{ $employees->links() }}</div>
        @endif
    </x-card>
</div>
