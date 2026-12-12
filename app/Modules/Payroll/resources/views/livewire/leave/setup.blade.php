<div>
    <x-page-header :title="__('Leave types and balances')" :description="__('Entitlements per leave year, carry forward and encashment. Balances = carried forward + entitlement + adjustments − approved leave.')">
        <x-button variant="secondary" :href="route('payroll.leave.index')">{{ __('Leave requests') }}</x-button>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :padding="false" :title="__('Balances for the leave year starting :y', ['y' => $yearLabel])">
                <div class="border-b border-line px-4 py-3"><x-input :label="__('Leave year')" type="number" min="2000" max="2100" wire:model.live="year" class="w-32" /></div>
                <x-table :empty="__('No active employees.')">
                    <x-slot:head>
                        <x-table.th>{{ __('Employee') }}</x-table.th>
                        @foreach ($tracked as $t)<x-table.th align="right">{{ $t->name }}</x-table.th>@endforeach
                    </x-slot:head>
                    @foreach ($employees as $e)
                        <tr wire:key="bal-{{ $e->id }}">
                            <x-table.td>{{ $e->name }} <span class="text-xs text-subtle">{{ $e->code }}</span></x-table.td>
                            @foreach ($tracked as $t)
                                <x-table.td align="right" @class(['text-danger' => \App\Support\Decimal::isNegative($balances[$e->id][$t->id])])>@qty($balances[$e->id][$t->id])</x-table.td>
                            @endforeach
                        </tr>
                    @endforeach
                </x-table>
            </x-card>

            <x-card :padding="false" :title="__('Leave types')">
                <x-table :empty="__('No leave types yet.')">
                    <x-slot:head><x-table.th>{{ __('Code') }}</x-table.th><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('Paid') }}</x-table.th><x-table.th align="right">{{ __('Days a year') }}</x-table.th><x-table.th align="right">{{ __('Carry forward') }}</x-table.th><x-table.th>{{ __('Encashable') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                    @foreach ($types as $t)
                        <tr wire:key="lt-{{ $t->id }}">
                            <x-table.td class="font-mono text-xs">{{ $t->code }}</x-table.td>
                            <x-table.td>{{ $t->name }}@if (! $t->is_active) <x-badge>{{ __('inactive') }}</x-badge>@endif</x-table.td>
                            <x-table.td>{{ $t->is_paid ? __('Yes') : __('No') }}</x-table.td>
                            <x-table.td align="right">@qty($t->yearly_days)</x-table.td>
                            <x-table.td align="right">{{ $t->carry_forward_max === null ? '—' : \App\Support\Format::qty($t->carry_forward_max) }}</x-table.td>
                            <x-table.td>{{ $t->encashable ? __('Yes') : __('No') }}</x-table.td>
                            <x-table.td align="right">
                                @can('leave_types.edit')
                                    <x-button size="sm" variant="ghost" wire:click="editType({{ $t->id }})">{{ __('Edit') }}</x-button>
                                @endcan
                            </x-table.td>
                        </tr>
                    @endforeach
                </x-table>
                @can('leave_types.create')
                    <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="newType">{{ __('Add leave type') }}</x-button></div>
                @endcan
            </x-card>

            @if ($showType)
                <form wire:submit="saveType">
<x-form-errors />
                    <x-card :title="__('Leave type')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input :label="__('Code')" wire:model="type.code" required />
                            <x-input :label="__('Name')" wire:model="type.name" required />
                            <x-input :label="__('Days a year')" type="number" step="0.5" min="0" wire:model="type.yearly_days" required :help="__('0 = not limited (e.g. unpaid leave).')" />
                            <x-input :label="__('Carry forward up to (days)')" type="number" step="0.5" min="0" wire:model="type.carry_forward_max" :help="__('Empty = unused days lapse.')" />
                            <x-checkbox wire:model="type.is_paid" :label="__('Paid leave')" />
                            <x-checkbox wire:model="type.encashable" :label="__('Unused days paid in final settlement')" />
                            <x-checkbox wire:model="type.is_active" :label="__('Active')" />
                        </div>
                        <x-slot:footer>
                            <x-button type="button" variant="ghost" wire:click="$set('showType', false)">{{ __('Cancel') }}</x-button>
                            <x-button type="submit">{{ __('Save') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endif
        </div>

        <div class="space-y-6">
            <form wire:submit="saveYearStart">
<x-form-errors :for="['year_start_month']" />
                <x-card :title="__('Leave year')">
                    <x-select :label="__('Leave year starts in')" wire:model="year_start_month" :options="$months" />
                    @can('leave_types.edit')
                        <x-slot:footer><x-button type="submit" variant="secondary">{{ __('Save') }}</x-button></x-slot:footer>
                    @endcan
                </x-card>
            </form>

            @can('leave_types.edit')
                <form wire:submit="adjust">
<x-form-errors :for="['adjust_employee_id', 'adjust_type_id', 'adjust_days', 'adjust_reason']" />
                    <x-card :title="__('Adjust a balance')" :description="__('Add days (or remove with a minus), e.g. the opening balance at go-live. Applies to the leave year shown.')">
                        <div class="space-y-3">
                            <x-select :label="__('Employee')" wire:model="adjust_employee_id" :options="$employees->pluck('name', 'id')->all()" placeholder="—" />
                            <x-select :label="__('Leave type')" wire:model="adjust_type_id" :options="$types->pluck('name', 'id')->all()" placeholder="—" />
                            <x-input :label="__('Days')" type="number" step="0.5" wire:model="adjust_days" />
                            <x-input :label="__('Reason')" wire:model="adjust_reason" />
                        </div>
                        <x-slot:footer><x-button type="submit" variant="secondary">{{ __('Adjust') }}</x-button></x-slot:footer>
                    </x-card>
                </form>
            @endcan
        </div>
    </div>
</div>
