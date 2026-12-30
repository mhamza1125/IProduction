<div class="space-y-6">
    <x-page-header :title="__('Pay setup')" :description="__('Allowance and deduction types and who gets them, shifts and who works them, public holidays and weekly off days. Payroll lists each allowance and deduction on the payslip.')" />
    @error('form') <p class="rounded-md bg-sunken px-4 py-3 text-sm text-danger">{{ $message }}</p> @enderror

    <x-card :title="__('Allowances and deductions')" :padding="false">
        <x-table :empty="__('No allowance or deduction types yet.')">
            <x-slot:head><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('Kind') }}</x-table.th><x-table.th>{{ __('Calculation') }}</x-table.th><x-table.th align="right">{{ __('Value') }}</x-table.th><x-table.th>{{ __('Taxable') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($components as $c)
                <tr wire:key="pc-{{ $c->id }}">
                    <x-table.td class="font-medium">{{ $c->name }}</x-table.td>
                    <x-table.td>{{ __(\App\Modules\Payroll\Models\PayComponent::KINDS[$c->kind]) }}</x-table.td>
                    <x-table.td>{{ __(\App\Modules\Payroll\Models\PayComponent::CALCS[$c->calc]) }}</x-table.td>
                    <x-table.td align="right">@can('salary.view'){{ $c->calc === 'percent' ? \App\Support\Decimal::round($c->value, 2).'%' : \App\Support\Format::money($c->value) }}@else — @endcan</x-table.td>
                    <x-table.td>{{ $c->taxable ? __('Yes') : __('No') }}</x-table.td>
                    <x-table.td><x-status :status="$c->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right">@can('pay_setup.edit')<x-button size="sm" variant="ghost" wire:click="toggleComponent({{ $c->id }})">{{ $c->is_active ? __('Deactivate') : __('Activate') }}</x-button>@endcan</x-table.td>
                </tr>
            @endforeach
        </x-table>
        @can('pay_setup.create')
            <form wire:submit="saveComponent" class="grid gap-3 border-t border-line p-4 sm:grid-cols-6">
                <x-form-errors :for="['component.name', 'component.kind', 'component.calc', 'component.value']" />
                <x-input :label="__('Name')" wire:model="component.name" class="sm:col-span-2" />
                <x-select :label="__('Kind')" wire:model="component.kind" :options="\App\Modules\Payroll\Models\PayComponent::KINDS" />
                <x-select :label="__('Calculation')" wire:model="component.calc" :options="\App\Modules\Payroll\Models\PayComponent::CALCS" />
                <x-input type="number" step="any" min="0" :label="__('Amount or %')" wire:model="component.value" />
                <div class="flex items-end gap-3"><x-checkbox wire:model="component.taxable" :label="__('Taxable')" /><x-button type="submit" size="sm">{{ __('Add') }}</x-button></div>
            </form>
        @endcan
    </x-card>

    <x-card :title="__('Who gets them')" :padding="false">
        <x-table :empty="__('No one has an allowance or deduction yet.')">
            <x-slot:head><x-table.th>{{ __('Employee') }}</x-table.th><x-table.th>{{ __('Allowance or deduction') }}</x-table.th><x-table.th align="right">{{ __('Own value') }}</x-table.th><x-table.th>{{ __('From') }}</x-table.th><x-table.th>{{ __('To') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($assignments as $a)
                <tr wire:key="epc-{{ $a->id }}">
                    <x-table.td>{{ $a->employee?->name }}</x-table.td>
                    <x-table.td>{{ $a->component?->name }}</x-table.td>
                    <x-table.td align="right">@can('salary.view'){{ $a->value === null ? '—' : \App\Support\Decimal::round($a->value, 2) }}@else — @endcan</x-table.td>
                    <x-table.td>@date($a->effective_from)</x-table.td>
                    <x-table.td>@if ($a->effective_to) @date($a->effective_to) @else <span class="text-subtle">{{ __('open') }}</span> @endif</x-table.td>
                    <x-table.td align="right">@if (! $a->effective_to) @can('pay_setup.edit')<x-button size="sm" variant="ghost" wire:click="endAssignment({{ $a->id }})">{{ __('End last month') }}</x-button>@endcan @endif</x-table.td>
                </tr>
            @endforeach
        </x-table>
        @can('pay_setup.edit')
            <form wire:submit="assign" class="grid gap-3 border-t border-line p-4 sm:grid-cols-6">
                <x-form-errors :for="['assignment.employee_id', 'assignment.pay_component_id', 'assignment.value', 'assignment.effective_from', 'assignment.effective_to']" />
                <x-select :label="__('Employee')" wire:model="assignment.employee_id" :options="$employees" :placeholder="__('Choose…')" class="sm:col-span-2" />
                <x-select :label="__('Allowance or deduction')" wire:model="assignment.pay_component_id" :options="$activeComponents" :placeholder="__('Choose…')" />
                <x-input type="number" step="any" min="0" :label="__('Own value (optional)')" wire:model="assignment.value" />
                <x-date-input :label="__('From')" wire:model="assignment.effective_from" />
                <div class="flex items-end gap-2"><x-date-input :label="__('To (optional)')" wire:model="assignment.effective_to" /><x-button type="submit" size="sm">{{ __('Assign') }}</x-button></div>
            </form>
        @endcan
    </x-card>

    <x-card :title="__('Shifts')" :padding="false">
        <x-table :empty="__('No shifts yet.')">
            <x-slot:head><x-table.th>{{ __('Shift') }}</x-table.th><x-table.th>{{ __('Hours') }}</x-table.th><x-table.th align="right">{{ __('Late grace') }}</x-table.th><x-table.th align="right">{{ __('Early-leave grace') }}</x-table.th><x-table.th align="right">{{ __('Overtime after') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
            @foreach ($shifts as $s)
                <tr wire:key="sh-{{ $s->id }}">
                    <x-table.td class="font-medium">{{ $s->name }} @if ($s->is_default) <x-badge color="blue">{{ __('Company default') }}</x-badge> @endif @if ($s->isOvernight()) <x-badge>{{ __('Night shift') }}</x-badge> @endif</x-table.td>
                    <x-table.td>{{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }}</x-table.td>
                    <x-table.td align="right">{{ $s->late_grace_minutes }} {{ __('min') }}</x-table.td>
                    <x-table.td align="right">{{ $s->early_grace_minutes }} {{ __('min') }}</x-table.td>
                    <x-table.td align="right">{{ $s->overtime_after_minutes }} {{ __('min') }}</x-table.td>
                    <x-table.td align="right">@if (! $s->is_default) @can('pay_setup.edit')<x-button size="sm" variant="ghost" wire:click="makeDefault({{ $s->id }})">{{ __('Make company default') }}</x-button>@endcan @endif</x-table.td>
                </tr>
            @endforeach
        </x-table>
        @can('pay_setup.create')
            <form wire:submit="saveShift" class="grid gap-3 border-t border-line p-4 sm:grid-cols-7">
                <x-form-errors :for="['shift.name', 'shift.start_time', 'shift.end_time', 'shift.late_grace_minutes', 'shift.early_grace_minutes', 'shift.overtime_after_minutes']" />
                <x-input :label="__('Name')" wire:model="shift.name" class="sm:col-span-2" />
                <x-input type="time" :label="__('Start')" wire:model="shift.start_time" />
                <x-input type="time" :label="__('End')" wire:model="shift.end_time" :help="__('Before the start: overnight.')" />
                <x-input type="number" min="0" :label="__('Late grace (min)')" wire:model="shift.late_grace_minutes" />
                <x-input type="number" min="0" :label="__('Early-leave grace (min)')" wire:model="shift.early_grace_minutes" />
                <div class="flex items-end gap-2"><x-input type="number" min="0" :label="__('Overtime after (min)')" wire:model="shift.overtime_after_minutes" /><x-button type="submit" size="sm">{{ __('Add') }}</x-button></div>
            </form>
        @endcan
        @can('pay_setup.edit')
            <form wire:submit="assignShift" class="grid gap-3 border-t border-line p-4 sm:grid-cols-4">
                <x-form-errors :for="['shiftAssignment.who', 'shiftAssignment.shift_id']" />
                <x-select :label="__('Employee or department')" wire:model="shiftAssignment.who" :options="$targets" :placeholder="__('Choose…')" class="sm:col-span-2" />
                <x-select :label="__('Shift')" wire:model="shiftAssignment.shift_id" :options="$activeShifts" :placeholder="__('None (use the next level)')" />
                <div class="flex items-end"><x-button type="submit" size="sm">{{ __('Assign shift') }}</x-button></div>
            </form>
        @endcan
        <div class="border-t border-line p-4">
            <p class="mb-2 text-xs text-subtle">{{ __('Which shift applies: the employee\'s own, else their department\'s, else the company default.') }}</p>
            <ul class="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($resolved as $r)
                    <li wire:key="rs-{{ $r['employee']->id }}">{{ $r['employee']->name }}: <span class="font-medium">{{ $r['shift']?->name ?? __('none') }}</span> <span class="text-subtle">({{ __($r['level']) }})</span></li>
                @endforeach
            </ul>
        </div>
    </x-card>

    <x-card :title="__('Public holidays and weekly off days')">
        <p class="text-sm text-muted">{{ __('Working days = days in the month less weekly off days and public holidays. Days not present and not on leave count as absent (unpaid).') }}</p>
        @can('pay_setup.edit')
            <form wire:submit="saveWeeklyOffs" class="mt-3 flex flex-wrap items-center gap-3">
                @foreach ($days as $n => $label)
                    <label class="flex items-center gap-1 text-sm"><input type="checkbox" value="{{ $n }}" wire:model="weeklyOffs" class="size-4 rounded border-line-strong bg-surface"> {{ $label }}</label>
                @endforeach
                <x-button type="submit" size="sm" variant="secondary">{{ __('Save weekly off days') }}</x-button>
            </form>
        @endcan
        <ul class="mt-4 divide-y divide-line text-sm">
            @forelse ($holidays as $h)
                <li wire:key="hd-{{ $h->id }}" class="flex items-center justify-between py-1.5"><span>@date($h->holiday_date) · {{ $h->name }}</span>@can('pay_setup.delete')<x-button size="sm" variant="ghost" wire:click="deleteHoliday({{ $h->id }})">{{ __('Remove') }}</x-button>@endcan</li>
            @empty
                <li class="py-1.5 text-subtle">{{ __('No public holidays yet.') }}</li>
            @endforelse
        </ul>
        @can('pay_setup.create')
            <form wire:submit="addHoliday" class="mt-3 grid gap-3 sm:grid-cols-4">
                <x-form-errors :for="['holiday.holiday_date', 'holiday.name']" />
                <x-date-input :label="__('Date')" wire:model="holiday.holiday_date" />
                <x-input :label="__('Holiday')" wire:model="holiday.name" class="sm:col-span-2" />
                <div class="flex items-end"><x-button type="submit" size="sm">{{ __('Add holiday') }}</x-button></div>
            </form>
        @endcan
    </x-card>
</div>
