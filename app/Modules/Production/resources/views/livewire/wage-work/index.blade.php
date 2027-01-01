<div>
    <x-page-header :title="__('Piece work')" :description="__('Pieces accepted from wage employees, contractors and makers at the rate in force (contractors: rate plus commission). Nothing is owed until another user approves it: approval posts the wages payable or the contractor payable. The person who recorded the work cannot approve it. Rejected pieces are unpaid unless approved.')" />
    @can('wage_work.create')
        <x-card class="mb-6" :title="__('Add work done (not from a PTC)')">
            <form wire:submit="addManual" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
<x-form-errors />
                <x-select :label="__('Employee')" wire:model="new_employee_id" :options="$wageEmployees" :placeholder="__('Choose…')" class="lg:col-span-2" />
                <x-date-input :label="__('Date')" wire:model="new_date" />
                <x-input :label="__('Work')" wire:model="new_description" :placeholder="__('Other work description')" />
                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="new_quantity" />
                <x-input :label="__('Rate')" type="number" step="any" min="0" wire:model="new_rate" />
                <div class="flex items-end lg:col-span-6"><x-button type="submit" size="sm" variant="secondary">{{ __('Add') }}</x-button></div>
            </form>
        </x-card>
    @endcan
    @if (auth()->user()->can('wage_work.print') && auth()->user()->can('salary.view'))
        {{-- A plain GET form: the pay sheet opens as a printout in a new tab. --}}
        <x-card class="mb-6" :title="__('Contractor pay sheet')" :description="__('Approved piece work owed to a contractor for a period: their team employee by employee and their own work, with the total to pay the contractor.')">
            <form method="GET" target="_blank" class="flex flex-wrap items-end gap-3"
                  x-data="{ contractor: '' }" x-bind:action="contractor ? @js(url('production/contractors')) + '/' + contractor + '/pay-sheet' : ''"
                  x-on:submit="if (! contractor) $event.preventDefault()">
                <label class="grid gap-1 text-sm"><span class="font-medium text-fg">{{ __('Contractor') }}</span>
                    <select x-model="contractor" class="w-64 rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong">
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach ($contractors as $id => $label) <option value="{{ $id }}">{{ $label }}</option> @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm"><span class="font-medium text-fg">{{ __('From') }}</span>
                    <input type="date" name="from" value="{{ now()->startOfMonth()->toDateString() }}" class="rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></label>
                <label class="grid gap-1 text-sm"><span class="font-medium text-fg">{{ __('To') }}</span>
                    <input type="date" name="to" value="{{ now()->toDateString() }}" class="rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></label>
                <x-button type="submit" size="sm" variant="secondary" icon="printer" x-bind:disabled="! contractor">{{ __('Print pay sheet') }}</x-button>
            </form>
        </x-card>
    @endif
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search worker, PTC…')" dates :export="auth()->user()->can('wage_work.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All') }}</option><option value="pending">{{ __('Pending') }}</option><option value="approved">{{ __('Approved') }}</option><option value="rejected">{{ __('Rejected') }}</option>
            </select>
            @can('wage_work.approve') <input wire:model="reason" placeholder="{{ __('Reason (to reject)') }}" aria-label="{{ __('Reason') }}" class="rounded-md border-0 py-2 text-sm ring-1 ring-inset ring-line-strong bg-surface"> @endcan
        </x-table.toolbar>
        <x-table :empty="__('No piece work.')">
            <x-slot:head>
                <x-table.th sortable="work_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Worker') }}</x-table.th><x-table.th>{{ __('PTC · stage') }}</x-table.th>
                <x-table.th sortable="quantity" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Accepted') }}</x-table.th><x-table.th align="right">{{ __('Rejected') }}</x-table.th>
                @can('salary.view')<x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th sortable="amount" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Amount') }}</x-table.th>@endcan
                <x-table.th>{{ __('Status') }}</x-table.th><x-table.th></x-table.th>
            </x-slot:head>
            @foreach ($rows as $w)
                <tr wire:key="ww-{{ $w->id }}">
                    <x-table.td>@date($w->work_date)</x-table.td>
                    <x-table.td>{{ $w->worker()->name }}@if ($w->contractor_id)<div class="text-xs text-subtle">{{ $w->contractor?->isMaker() ? __('Maker') : __('Contractor') }}</div>@endif
                        @if ($w->paidTo)<div class="text-xs text-subtle">{{ __('paid to :name', ['name' => $w->paidTo->name]) }}</div>@endif</x-table.td>
                    <x-table.td class="text-xs">{{ $w->description }} @if ($w->ptc)<a href="{{ route('production.ptcs.show', $w->ptc) }}" wire:navigate class="font-mono text-link hover:underline">{{ $w->ptc->number }}</a>@endif {{ $w->stage?->name }}</x-table.td>
                    <x-table.td align="right">@qty($w->quantity)</x-table.td>
                    <x-table.td align="right">@qty($w->rejected_qty)@if ((float) $w->paid_rejected_qty)<div class="text-xs">{{ __('paid') }} @qty($w->paid_rejected_qty)</div>@endif</x-table.td>
                    @can('salary.view')<x-table.td align="right">@money($w->rate, null, 4)@if ($w->commission_rate !== null)<div class="text-xs text-subtle">+ @money($w->commission_rate, null, 4) {{ __('commission') }}</div>@endif</x-table.td><x-table.td align="right">@money($w->amount)</x-table.td>@endcan
                    <x-table.td><x-status :status="$w->status" /></x-table.td>
                    <x-table.td class="whitespace-nowrap">
                        @if ($w->status === 'pending')
                            @can('wage_work.approve')
                                @can('wage_work.override') @if ((float) $w->rejected_qty)<input type="number" step="any" min="0" wire:model="paidRejected.{{ $w->id }}" placeholder="{{ __('Pay rejected') }}" aria-label="{{ __('Rejected pieces to pay') }}" class="w-24 rounded-md border-0 py-1 text-end text-xs ring-1 ring-line-strong bg-surface">@endif @endcan
                                @if (\App\Support\Documents\SeparationOfDuties::isCreator($w->created_by))
                                    <span class="text-xs text-subtle">{{ __('You recorded this; another user approves.') }}</span>
                                @else
                                    <x-button size="sm" wire:click="approve({{ $w->id }})">{{ __('Approve') }}</x-button>
                                @endif
                                <x-button size="sm" variant="ghost" wire:click="reject({{ $w->id }})">{{ __('Reject') }}</x-button>
                            @endcan
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($rows->hasPages()) <div class="border-t border-line px-4 py-3">{{ $rows->links() }}</div> @endif
    </x-card>
</div>
