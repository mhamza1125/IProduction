<div>
    <x-page-header :title="__('Daily attendance')" :description="__('Worked out from device punches and the shift: first in, last out, late, early leave and overtime. Days with one punch are flagged. Apply the month to fill payroll attendance.')">
        @can('attendance.edit')
            <x-button wire:click="applyToMonth" wire:confirm="{{ __('Update this month\'s attendance (days present, late and overtime) from these days?') }}">{{ __('Apply to month') }}</x-button>
        @endcan
    </x-page-header>

    @if ($day)
        <x-card :title="$day->employee->name.' · '.\App\Support\Format::date($day->work_date)" class="mb-6 max-w-3xl">
            <ul class="divide-y divide-line text-sm">
                @foreach ($punches as $p)
                    <li class="flex items-center justify-between gap-2 py-1.5" wire:key="pp-{{ $p->id }}">
                        <span @class(['line-through text-subtle' => $p->voided_at])>{{ $p->punched_at->format('H:i:s') }} · {{ $p->source === 'manual' ? __('added by :u: :r', ['u' => $p->creator?->name, 'r' => $p->reason]) : __('device') }}</span>
                        @if ($p->voided_at)
                            <span class="text-xs text-subtle">{{ __('voided: :r', ['r' => $p->void_reason]) }}</span>
                        @else
                            @can('attendance_devices.edit')
                                <x-button size="sm" variant="ghost" wire:click="voidPunch({{ $p->id }})">{{ __('Void') }}</x-button>
                            @endcan
                        @endif
                    </li>
                @endforeach
            </ul>
            @can('attendance_devices.edit')
                <form wire:submit="addPunch" class="mt-4 flex flex-wrap items-end gap-2">
<x-form-errors />
                    <x-input :label="__('Add a punch at')" type="time" wire:model="punchTime" />
                    <x-input :label="__('Reason (needed to add or void)')" wire:model="reason" class="min-w-64 flex-1" />
                    <x-button type="submit">{{ __('Add punch') }}</x-button>
                </form>
            @endcan
            <x-slot:footer><x-button variant="ghost" wire:click="$set('dayId', null)">{{ __('Close') }}</x-button></x-slot:footer>
        </x-card>
    @endif

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search…')" :export="auth()->user()->can('attendance_devices.export')">
            <input type="month" wire:model.live="month" aria-label="{{ __('Month') }}" class="rounded-md border-0 bg-surface py-2 text-sm ring-1 ring-inset ring-line-strong">
            <select wire:model.live="employee" aria-label="{{ __('Employee') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong"><option value="">{{ __('All employees') }}</option>@foreach ($employees as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
            <select wire:model.live="flag" aria-label="{{ __('Show') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All days') }}</option><option value="missing">{{ __('Missing punch') }}</option><option value="late">{{ __('Late') }}</option><option value="early">{{ __('Early leave') }}</option><option value="overtime">{{ __('Overtime') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No attendance from devices for this month.')">
            <x-slot:head>
                <x-table.th sortable="work_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th><x-table.th>{{ __('Employee') }}</x-table.th>
                <x-table.th>{{ __('In') }}</x-table.th><x-table.th>{{ __('Out') }}</x-table.th><x-table.th align="right">{{ __('Worked') }}</x-table.th>
                <x-table.th sortable="late_minutes" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Late') }}</x-table.th><x-table.th align="right">{{ __('Early') }}</x-table.th>
                <x-table.th sortable="overtime_minutes" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Overtime') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($days as $d)
                <tr wire:key="ad-{{ $d->id }}" class="cursor-pointer hover:bg-hover" wire:click="open({{ $d->id }})">
                    <x-table.td>@date($d->work_date)</x-table.td><x-table.td>{{ $d->employee->name }}</x-table.td>
                    <x-table.td>{{ substr((string) $d->first_in, 0, 5) }}</x-table.td><x-table.td>{{ substr((string) $d->last_out, 0, 5) }}</x-table.td>
                    <x-table.td align="right">{{ intdiv($d->worked_minutes, 60) }}:{{ str_pad((string) ($d->worked_minutes % 60), 2, '0', STR_PAD_LEFT) }}</x-table.td>
                    <x-table.td align="right">{{ $d->late_minutes ?: '' }}</x-table.td><x-table.td align="right">{{ $d->early_minutes ?: '' }}</x-table.td><x-table.td align="right">{{ $d->overtime_minutes ?: '' }}</x-table.td>
                    <x-table.td>
                        @if ($d->status === 'missing_punch')
                            <x-badge color="amber">{{ __('Missing punch') }}</x-badge>
                        @else
                            <span class="text-xs text-subtle">{{ __('Present') }}</span>
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($days->hasPages())<div class="border-t border-line px-4 py-3">{{ $days->links() }}</div>@endif
    </x-card>
</div>
