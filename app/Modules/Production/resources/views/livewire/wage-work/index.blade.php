<div>
    <x-page-header title="Piece work" description="Pieces accepted from wage employees and contractors at the rate in force. Nothing is owed until another user approves it: approval posts the wages payable or the contractor payable. The person who recorded the work cannot approve it. Rejected pieces are unpaid unless approved." />
    @can('wage_work.create')
        <x-card class="mb-6" title="Add work done (not from a PTC)">
            <form wire:submit="addManual" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
<x-form-errors />
                <x-select label="Employee" wire:model="new_employee_id" :options="$wageEmployees" placeholder="Choose…" class="lg:col-span-2" />
                <x-date-input label="Date" wire:model="new_date" />
                <x-input label="Work" wire:model="new_description" placeholder="Other work description" />
                <x-input label="Quantity" type="number" step="any" min="0" wire:model="new_quantity" />
                <x-input label="Rate" type="number" step="any" min="0" wire:model="new_rate" />
                <div class="flex items-end lg:col-span-6"><x-button type="submit" size="sm" variant="secondary">Add</x-button></div>
            </form>
        </x-card>
    @endcan
    <x-card :padding="false">
        <x-table.toolbar placeholder="Search worker, PTC…" dates :export="auth()->user()->can('wage_work.export')">
            <select wire:model.live="status" aria-label="Status" class="rounded-md border-0 bg-surface py-2 pl-3 pr-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">All</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="rejected">Rejected</option>
            </select>
            @can('wage_work.approve') <input wire:model="reason" placeholder="Reason (to reject)" aria-label="Reason" class="rounded-md border-0 py-2 text-sm ring-1 ring-inset ring-line-strong bg-surface"> @endcan
        </x-table.toolbar>
        <x-table empty="No piece work.">
            <x-slot:head>
                <x-table.th sortable="work_date" :sort-field="$sortField" :sort-direction="$sortDirection">Date</x-table.th>
                <x-table.th>Worker</x-table.th><x-table.th>PTC · stage</x-table.th>
                <x-table.th sortable="quantity" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">Accepted</x-table.th><x-table.th align="right">Rejected</x-table.th>
                @can('salary.view')<x-table.th align="right">Rate</x-table.th><x-table.th sortable="amount" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">Amount</x-table.th>@endcan
                <x-table.th>Status</x-table.th><x-table.th></x-table.th>
            </x-slot:head>
            @foreach ($rows as $w)
                <tr wire:key="ww-{{ $w->id }}">
                    <x-table.td>@date($w->work_date)</x-table.td>
                    <x-table.td>{{ $w->worker()->name }}@if ($w->contractor_id)<div class="text-xs text-subtle">Contractor</div>@endif</x-table.td>
                    <x-table.td class="text-xs">{{ $w->description }} @if ($w->ptc)<a href="{{ route('production.ptcs.show', $w->ptc) }}" wire:navigate class="font-mono text-link hover:underline">{{ $w->ptc->number }}</a>@endif {{ $w->stage?->name }}</x-table.td>
                    <x-table.td align="right">@qty($w->quantity)</x-table.td>
                    <x-table.td align="right">@qty($w->rejected_qty)@if ((float) $w->paid_rejected_qty)<div class="text-xs">paid @qty($w->paid_rejected_qty)</div>@endif</x-table.td>
                    @can('salary.view')<x-table.td align="right">@money($w->rate, null, 4)</x-table.td><x-table.td align="right">@money($w->amount)</x-table.td>@endcan
                    <x-table.td><x-status :status="$w->status" /></x-table.td>
                    <x-table.td class="whitespace-nowrap">
                        @if ($w->status === 'pending')
                            @can('wage_work.approve')
                                @can('wage_work.override') @if ((float) $w->rejected_qty)<input type="number" step="any" min="0" wire:model="paidRejected.{{ $w->id }}" placeholder="Pay rejected" aria-label="Rejected pieces to pay" class="w-24 rounded-md border-0 py-1 text-right text-xs ring-1 ring-line-strong bg-surface">@endif @endcan
                                @if (\App\Support\Documents\SeparationOfDuties::isCreator($w->created_by))
                                    <span class="text-xs text-subtle">You recorded this; another user approves.</span>
                                @else
                                    <x-button size="sm" wire:click="approve({{ $w->id }})">Approve</x-button>
                                @endif
                                <x-button size="sm" variant="ghost" wire:click="reject({{ $w->id }})">Reject</x-button>
                            @endcan
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($rows->hasPages()) <div class="border-t border-line px-4 py-3">{{ $rows->links() }}</div> @endif
    </x-card>
</div>
