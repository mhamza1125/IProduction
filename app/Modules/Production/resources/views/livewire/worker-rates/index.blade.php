<div>
    <x-page-header :title="__('Worker rates')" :description="__('Individual piece rates. A worker\'s own rate for a stage replaces the route\'s standard rate from its effective date; an item-specific rate beats an all-items rate. Work already recorded keeps the rate it was paid at.')">
        @if (auth()->user()->can('worker_rates.create') && auth()->user()->can('salary.view'))
            <x-button wire:click="create" icon="plus">{{ __('New rate') }}</x-button>
        @endif
    </x-page-header>

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search worker, stage, item…')" dates :export="auth()->user()->can('worker_rates.export')">
            <select wire:model.live="workerType" aria-label="{{ __('Worker type') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('Employees and contractors') }}</option><option value="employee">{{ __('Employees') }}</option><option value="contractor">{{ __('Contractors') }}</option>
            </select>
            <select wire:model.live="stageFilter" aria-label="{{ __('Stage') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All stages') }}</option>
                @foreach ($stages as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="active">{{ __('Active') }}</option><option value="inactive">{{ __('Inactive') }}</option><option value="">{{ __('All') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No individual rates. Everyone is paid the route\'s standard stage rate.')">
            <x-slot:head>
                <x-table.th>{{ __('Worker') }}</x-table.th>
                <x-table.th>{{ __('Stage') }}</x-table.th>
                <x-table.th>{{ __('Item') }}</x-table.th>
                @can('salary.view') <x-table.th sortable="rate" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Rate per piece') }}</x-table.th> @endcan
                <x-table.th sortable="effective_from" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('From') }}</x-table.th>
                <x-table.th>{{ __('Status') }}</x-table.th>
                <x-table.th><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
            </x-slot:head>
            @foreach ($rates as $r)
                <tr wire:key="wr-{{ $r->id }}">
                    <x-table.td class="font-medium text-fg">{{ $r->workerName() }} <x-badge :color="$r->worker_type === 'employee' ? 'blue' : 'amber'">{{ $r->worker_type === 'employee' ? 'Employee' : 'Contractor' }}</x-badge></x-table.td>
                    <x-table.td>{{ $r->stage->name }}</x-table.td>
                    <x-table.td wide>{{ $r->item ? $r->item->code.' · '.$r->item->name : 'All items' }}</x-table.td>
                    @can('salary.view') <x-table.td align="right">@qty($r->rate)@if ($r->commission !== null && (float) $r->commission > 0)<div class="text-xs text-subtle">+ @qty($r->commission) {{ __('commission') }}</div>@endif</x-table.td> @endcan
                    <x-table.td>@date($r->effective_from)</x-table.td>
                    <x-table.td><x-status :status="$r->is_active ? 'active' : 'inactive'" /></x-table.td>
                    <x-table.td align="right">
                        @if (auth()->user()->can('worker_rates.edit') && auth()->user()->can('salary.view')) <x-button variant="ghost" size="sm" wire:click="edit({{ $r->id }})">{{ __('Edit') }}</x-button> @endif
                        @if ($r->is_active) @can('worker_rates.delete') <x-button variant="ghost" size="sm" wire:click="deactivate({{ $r->id }})" wire:confirm="{{ __('Deactivate this rate? It stops applying to new work; work already recorded is not changed.') }}">{{ __('Deactivate') }}</x-button> @endcan @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($rates->hasPages()) <div class="border-t border-line px-4 py-3">{{ $rates->links() }}</div> @endif
    </x-card>

    <x-modal wire:model="showForm" :title="$editingId ? 'Edit rate' : 'New rate'">
        <form wire:submit="save" id="rate-form" class="grid gap-4" data-save-shortcut>
<x-form-errors />
            <x-select :label="__('Worker type')" wire:model.live="worker_type" :options="['employee' => __('Wage employee'), 'contractor' => __('Contractor or maker')]" required />
            @if ($worker_type === 'employee')
                <x-select :label="__('Employee')" wire:model="employee_id" :options="$employees" :placeholder="__('Choose…')" required :help="__('Only wage (piece-rate) employees are listed.')" />
            @else
                <x-select :label="__('Contractor')" wire:model="contractor_id" :options="$contractors" :placeholder="__('Choose…')" required />
            @endif
            <x-select :label="__('Stage')" wire:model="stage_id" :options="$stages" :placeholder="__('Choose…')" required />
            <x-select :label="__('Item')" wire:model="item_id" :options="$items" :placeholder="__('All items')" :help="__('Leave as All items unless this worker is paid differently for one product.')" />
            @if ($worker_type === 'contractor')
                <div x-data="{ r: @js($rate), c: @js($commission), get total() { const t = (parseFloat(String(this.r).replace(/,/g, '')) || 0) + (parseFloat(String(this.c).replace(/,/g, '')) || 0); return t ? (Math.round(t * 10000) / 10000).toLocaleString() : '—'; } }">
                    <p class="mb-1 text-sm font-medium text-muted">{{ __('Per piece') }} ({{ base_currency() }}) <span class="text-danger">*</span></p>
                    <div class="flex items-center gap-2">
                        <input type="text" inputmode="decimal" x-model="r" wire:model="rate" placeholder="{{ __('Rate') }}" aria-label="{{ __('Rate per piece') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface placeholder:text-subtle">
                        <span class="text-subtle">+</span>
                        <input type="text" inputmode="decimal" x-model="c" wire:model="commission" placeholder="{{ __('Commission') }}" aria-label="{{ __('Commission per piece') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface placeholder:text-subtle">
                        <span class="text-subtle">=</span>
                        <span class="w-28 rounded-md bg-sunken py-1.5 pe-2 text-end text-sm font-semibold tabular text-fg" x-text="total"></span>
                    </div>
                    @error('rate') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    @error('commission') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-subtle">{{ __('Commission is for contractors: paid with the rate as one amount and counted in the product cost. Leave it empty for makers.') }}</p>
                </div>
                <x-date-input :label="__('Effective from')" wire:model="effective_from" required />
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input :label="'Rate per piece ('.base_currency().')'" wire:model="rate" inputmode="decimal" required />
                    <x-date-input :label="__('Effective from')" wire:model="effective_from" required />
                </div>
            @endif
            <x-input :label="__('Notes')" wire:model="notes" />
            <x-checkbox wire:model="is_active" :label="__('Active')" />
            <p class="text-xs text-subtle">{{ __('To change a rate from a later date, add a new rate with that date instead of editing this one; the old rate stays on record for earlier work.') }}</p>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="rate-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
