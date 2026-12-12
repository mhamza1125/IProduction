<div x-data="{ ask: null }">
    <x-page-header :title="'Contractor job '.$job->number" :description="$job->contractor->name.' · '.\App\Support\Format::date($job->job_date).($job->due_date ? ' · due '.\App\Support\Format::date($job->due_date) : '')">
        <x-status :status="$job->status" />
    </x-page-header>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        @if ($job->isDraft())
            @can('contractor_jobs.edit') <x-button variant="secondary" :href="route('production.jobs.edit', $job)" icon="pencil">{{ __('Edit') }}</x-button> @endcan
            @can('contractor_jobs.approve') @if (\App\Support\Documents\SeparationOfDuties::blocks($job)) <span class="text-xs text-subtle" title="{{ __('The person who created a document cannot approve it.') }}">{{ __('Awaiting approval by another user') }}</span> @else <x-button wire:click="approve" wire:confirm="Approve {{ $job->number }}?">{{ __('Approve') }}</x-button> @endif @endcan
            @can('contractor_jobs.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
        @if ($job->status === 'approved')
            @can('contractor_jobs.approve') <x-button variant="ghost" x-on:click="ask = 'draft'">{{ __('Return to draft') }}</x-button> @endcan
            @can('contractor_jobs.cancel') <x-button variant="ghost" x-on:click="ask = 'cancel'">{{ __('Cancel') }}</x-button> @endcan
        @endif
        @if ($job->isOpen())
            @can('contractor_jobs.cancel') <x-button variant="ghost" x-on:click="ask = 'close'">{{ __('Close job') }}</x-button> @endcan
        @endif
        @if (! $job->isDraft())
            @can('contractor_jobs.print') <a href="{{ route('production.jobs.print', $job) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover"><x-icon name="printer" class="size-4" /> {{ __('Print') }}</a> @endcan
        @endif
        <div x-show="ask" x-cloak class="mt-2 flex w-full flex-wrap items-end gap-2 rounded-md bg-sunken p-3">
            <x-input :label="__('Reason')" wire:model="reason" class="min-w-64 flex-1" />
            <x-button x-show="ask === 'draft'" wire:click="returnToDraft" x-on:click="ask = null">{{ __('Return to draft') }}</x-button>
            <x-button x-show="ask === 'cancel'" variant="danger" wire:click="cancel" x-on:click="ask = null">{{ __('Cancel job') }}</x-button>
            <x-button x-show="ask === 'close'" variant="danger" wire:click="close" x-on:click="ask = null">{{ __('Close job') }}</x-button>
            <x-button variant="ghost" x-on:click="ask = null">{{ __('Close') }}</x-button>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :title="__('Output')" :padding="false">
                <x-table>
                    <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Stage') }}</x-table.th><x-table.th align="right">{{ __('Agreed') }}</x-table.th>@can('cost.view')<x-table.th align="right">{{ __('Rate') }}</x-table.th>@endcan<x-table.th align="right">{{ __('Received') }}</x-table.th><x-table.th align="right">{{ __('Accepted') }}</x-table.th><x-table.th align="right">{{ __('Rejected') }}</x-table.th><x-table.th align="right">{{ __('Paid') }}</x-table.th><x-table.th align="right">{{ __('Short') }}</x-table.th></x-slot:head>
                    @foreach ($job->lines as $l)
                        <tr wire:key="l-{{ $l->id }}">
                            <x-table.td wide>{{ $l->variant->fullLabel() }}</x-table.td><x-table.td>{{ $l->stage?->name ?? 'Finished' }}</x-table.td>
                            <x-table.td align="right">@qty($l->quantity)</x-table.td>@can('cost.view')<x-table.td align="right">@money($l->rate, null, 4)</x-table.td>@endcan
                            <x-table.td align="right">@qty($l->received_qty)</x-table.td><x-table.td align="right">@qty($l->accepted_qty)</x-table.td>
                            <x-table.td align="right">@qty($l->rejected_qty)</x-table.td><x-table.td align="right">@qty($l->paid_qty)</x-table.td><x-table.td align="right">@qty($l->short())</x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>

            @if ($job->isOpen())
                @can('contractor_jobs.post')
                    <div class="grid gap-6 lg:grid-cols-2">
                        <x-card :title="__('Issue material')">
                            <form wire:submit="issue" class="grid gap-3">
<x-form-errors :for="['date', 'issue_qty', 'issue_variant_id']" />
                                <x-select :label="__('Material')" wire:model="issue_variant_id" :options="$materialOptions" :placeholder="__('Choose…')" />
                                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="issue_qty" />
                                <x-date-input :label="__('Date')" wire:model="date" />
                                <x-button type="submit">{{ __('Issue to contractor') }}</x-button>
                            </form>
                        </x-card>
                        <x-card :title="__('Receive output')">
                            <form wire:submit="receive" class="grid gap-3 sm:grid-cols-2">
<x-form-errors :for="['accepted', 'line_id', 'over_action', 'received', 'reject_reason', 'rejected']" />
                                <x-select :label="__('Line')" wire:model="line_id" :options="$job->lines->mapWithKeys(fn ($l) => [$l->id => $l->variant->sku])" :placeholder="__('Choose…')" class="sm:col-span-2" />
                                <x-input :label="__('Received')" type="number" step="any" min="0" wire:model="received" />
                                <x-input :label="__('Accepted')" type="number" step="any" min="0" wire:model="accepted" />
                                <x-input :label="__('Rejected')" type="number" step="any" min="0" wire:model="rejected" />
                                <x-input :label="__('Rejection reason')" wire:model="reject_reason" />
                                <x-select :label="__('If more than agreed')" wire:model="over_action" :options="$overActions" placeholder="—" class="sm:col-span-2" />
                                <x-button type="submit" class="sm:col-span-2">{{ __('Receive') }}</x-button>
                            </form>
                        </x-card>
                    </div>
                @endcan
            @endif

            @if (! $job->isDraft())
                <x-card :title="__('Material reconciliation')" :description="__('Issued = used + returned + wastage + still held by the contractor.')" :padding="false">
                    <x-table :empty="__('No material issued.')">
                        <x-slot:head><x-table.th>{{ __('Material') }}</x-table.th><x-table.th align="right">{{ __('Expected') }}</x-table.th><x-table.th align="right">{{ __('Issued') }}</x-table.th><x-table.th align="right">{{ __('Used') }}</x-table.th><x-table.th align="right">{{ __('Returned') }}</x-table.th><x-table.th align="right">{{ __('Wastage') }}</x-table.th><x-table.th align="right">{{ __('Held') }}</x-table.th></x-slot:head>
                        @foreach ($reconciliation as $r)
                            <tr wire:key="r-{{ $r['variant']->id }}">
                                <x-table.td>{{ $r['variant']->fullLabel() }}</x-table.td><x-table.td align="right">@qty($r['expected'])</x-table.td><x-table.td align="right">@qty($r['issued'])</x-table.td>
                                <x-table.td align="right">@qty($r['consumed'])</x-table.td><x-table.td align="right">@qty($r['returned'])</x-table.td><x-table.td align="right">@qty($r['wastage'])</x-table.td>
                                <x-table.td align="right" class="font-semibold">@qty($r['held'])</x-table.td>
                            </tr>
                        @endforeach
                    </x-table>
                    @if ($heldRows->isNotEmpty() && $job->isOpen())
                        @can('contractor_jobs.post')
                            <div class="space-y-2 border-t border-line p-4">
                                @foreach ($heldRows as $h)
                                    @php($key = $h['item_variant_id'].'-'.$h['lot_id'])
                                    <div wire:key="hr-{{ $key }}" class="flex flex-wrap items-end gap-2 text-sm">
                                        <span class="min-w-48">{{ $heldNames[$h['item_variant_id']]?->fullLabel() }} · {{ __('lot') }} {{ $h['lot_id'] }} · {{ __('held') }} @qty($h['quantity'])</span>
                                        <input type="number" step="any" min="0" wire:model="held.{{ $key }}" aria-label="{{ __('Quantity') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                                        <x-button size="sm" variant="secondary" wire:click="settleHeld('{{ $key }}', 'return')">{{ __('Return to store') }}</x-button>
                                        <x-button size="sm" variant="ghost" wire:click="settleHeld('{{ $key }}', 'waste')">{{ __('Wastage') }}</x-button>
                                        @error("held.$key") <span class="text-xs text-danger">{{ $message }}</span> @enderror
                                    </div>
                                @endforeach
                                <x-input :label="__('Reason (required for wastage)')" wire:model="reason" class="max-w-md" />
                            </div>
                        @endcan
                    @endif
                </x-card>

                <x-card :title="__('Transactions')" :padding="false">
                    <x-table :empty="__('Nothing recorded yet.')">
                        <x-slot:head><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th><x-table.th>{{ __('Item / lot') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Accepted · rejected · paid') }}</x-table.th>@can('cost.view')<x-table.th align="right">{{ __('Amount') }}</x-table.th>@endcan<x-table.th>{{ __('Note') }}</x-table.th></x-slot:head>
                        @foreach ($transactions as $t)
                            <tr wire:key="t-{{ $t->id }}">
                                <x-table.td>@date($t->transaction_date)</x-table.td><x-table.td>{{ \App\Modules\Production\Models\ContractorJobTransaction::TYPES[$t->type] }}</x-table.td>
                                <x-table.td class="text-xs">{{ $t->variant->sku }}@if ($t->lot) · {{ $t->lot->lot_number }}@endif</x-table.td>
                                <x-table.td align="right">@qty($t->quantity)</x-table.td>
                                <x-table.td align="right" class="text-xs">@if ($t->type === 'receipt')@qty($t->accepted_qty) · @qty($t->rejected_qty) · @qty($t->paid_qty)@endif</x-table.td>
                                @can('cost.view')<x-table.td align="right">@if ($t->amount !== null)@money($t->amount)@endif</x-table.td>@endcan
                                <x-table.td class="text-xs">{{ $t->over_receipt_action ? \App\Modules\Production\Services\ContractorJobs::OVER_RECEIPT_ACTIONS[$t->over_receipt_action] : '' }} {{ $t->reason }}</x-table.td>
                            </tr>
                        @endforeach
                    </x-table>
                </x-card>
            @endif
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$job" :key="'a-'.$job->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Contractor')"><a href="{{ route('people.contractors.show', $job->contractor_id) }}" wire:navigate class="text-link hover:underline">{{ $job->contractor->name }}</a></x-people::detail>
                    <x-people::detail :label="__('Order line')">@if ($job->orderLine)<a href="{{ route('sales.orders.show', $job->orderLine->sales_order_id) }}" wire:navigate class="text-link hover:underline">{{ $job->orderLine->order->number }}</a>@else — @endif</x-people::detail>
                    <x-people::detail :label="__('Payment basis')" :value="\Illuminate\Support\Str::headline($job->payment_basis)" />
                    <x-people::detail :label="__('Notes')" :value="$job->notes" />
                    @if ($job->close_reason) <x-people::detail :label="__('Close reason')" :value="$job->close_reason" /> @endif
                </dl>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$job" :key="'n-'.$job->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$job" :key="'h-'.$job->id" /></x-card>
        </div>
    </div>
</div>
