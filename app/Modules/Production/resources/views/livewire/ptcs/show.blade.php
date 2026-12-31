@php($unit = $ptc->variant->item->stockUnit->symbol)
<div x-data="{ ask: null }">
    <x-page-header :title="'PTC '.$ptc->number" :description="$ptc->variant->fullLabel().' · planned '.\App\Support\Format::qty($ptc->planned_qty).' '.$unit.($ptc->orderLine ? ' · '.$ptc->orderLine->order->number.' '.$ptc->orderLine->order->customer->name : ' · for stock')">
        <x-status :status="$ptc->status" />
        <x-print-labels entity="ptc" :ids="[$ptc->id]" />
    </x-page-header>

    <div class="mb-6 flex flex-wrap items-center gap-2">
        @if ($ptc->isDraft())
            @can('ptcs.edit') <x-button variant="secondary" :href="route('production.ptcs.edit', $ptc)" icon="pencil">{{ __('Edit') }}</x-button> @endcan
            @can('ptcs.approve') @if (\App\Support\Documents\SeparationOfDuties::blocks($ptc)) <span class="text-xs text-subtle" title="{{ __('The person who created a document cannot approve it.') }}">{{ __('Awaiting approval by another user') }}</span> @else <x-button wire:click="approve" wire:confirm="Approve {{ $ptc->number }}? This copies the route and BOM.">{{ __('Approve') }}</x-button> @endif @endcan
            @can('ptcs.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
        @if (in_array($ptc->status, ['approved', 'in_progress', 'on_hold'], true))
            @can('ptcs.edit')
                @if ($ptc->status === 'on_hold')
                    <x-button variant="secondary" wire:click="status('resume')">{{ __('Resume') }}</x-button>
                @else
                    <x-button variant="ghost" x-on:click="ask = 'hold'">{{ __('Put on hold') }}</x-button>
                @endif
                <x-button wire:click="status('complete')" wire:confirm="Complete {{ $ptc->number }}? Material still held is counted as used.">{{ __('Complete') }}</x-button>
                <x-button variant="ghost" x-on:click="ask = 'close_early'">{{ __('Close early') }}</x-button>
            @endcan
            @can('ptcs.override') @if ($ptc->children->isNotEmpty()) <x-button variant="ghost" x-on:click="ask = 'override_complete'">{{ __('Complete with open children') }}</x-button> @endif @endcan
        @endif
        @if (! $ptc->isFinished() && $transactions->isEmpty() && ! $ptc->isDraft())
            @can('ptcs.cancel') <x-button variant="ghost" x-on:click="ask = 'cancel'">{{ __('Cancel') }}</x-button> @endcan
        @endif
        @if (! $ptc->isDraft())
            @can('ptcs.print') <a href="{{ route('production.ptcs.print', $ptc) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover"><x-icon name="printer" class="size-4" /> {{ __('PTC card') }}</a> @endcan
        @endif
        <div x-show="ask" x-cloak class="mt-2 flex w-full flex-wrap items-end gap-2 rounded-md bg-sunken p-3">
            <x-input :label="__('Reason (say what happens to remaining stock when closing early)')" wire:model="reason" class="min-w-64 flex-1" />
            <x-button x-show="ask === 'hold'" wire:click="status('hold')" x-on:click="ask = null">{{ __('Put on hold') }}</x-button>
            <x-button x-show="ask === 'cancel'" variant="danger" wire:click="status('cancel')" x-on:click="ask = null">{{ __('Cancel PTC') }}</x-button>
            <x-button x-show="ask === 'close_early'" variant="danger" wire:click="status('close_early')" x-on:click="ask = null">{{ __('Close early') }}</x-button>
            <x-button x-show="ask === 'override_complete'" variant="danger" wire:click="status('override_complete')" x-on:click="ask = null">{{ __('Complete anyway') }}</x-button>
            <x-button variant="ghost" x-on:click="ask = null">{{ __('Close') }}</x-button>
        </div>
    </div>

    @if (! $ptc->isDraft())
        <x-card :title="__('Stage board')" :padding="false" class="mb-6">
            <x-table>
                <x-slot:head>
                    <x-table.th>{{ __('Stage') }}</x-table.th><x-table.th>{{ __('Machine and rates') }}</x-table.th><x-table.th align="right">{{ __('Issued') }}</x-table.th><x-table.th align="right">{{ __('Received') }}</x-table.th>
                    <x-table.th align="right">{{ __('Rejected') }}</x-table.th><x-table.th align="right">{{ __('Pending (with workers') }})</x-table.th><x-table.th align="right">{{ __('Available') }}</x-table.th><x-table.th>{{ __('Who has it') }}</x-table.th>
                </x-slot:head>
                @foreach ($board as $row)
                    @php($s = $row['stage'])
                    <tr wire:key="st-{{ $s->id }}" @class(['opacity-50' => $s->is_skipped])>
                        <x-table.td class="font-medium">{{ $s->sequence }}. {{ $s->stage->name }} @if ($s->is_optional)<x-badge color="zinc">{{ __('optional') }}</x-badge>@endif @if ($s->is_skipped)<div class="text-xs text-subtle">{{ __('Skipped:') }} {{ $s->skip_reason }}</div>@endif</x-table.td>
                        <x-table.td class="text-xs">@if ($s->machine){{ $s->machine }}@endif @can('cost.view')@if ($s->wage_rate)<div>{{ __('wage') }} @money($s->wage_rate, null, 4)</div>@endif @if ($s->contractor_rate)<div>{{ __('contractor') }} @money($s->contractor_rate, null, 4)@if ($s->contractor_commission) + @money($s->contractor_commission, null, 4) {{ __('commission') }}@endif</div>@endif @if ($s->maker_rate)<div>{{ __('maker') }} @money($s->maker_rate, null, 4)</div>@endif @endcan</x-table.td>
                        <x-table.td align="right">@qty($s->issued_qty)</x-table.td>
                        <x-table.td align="right">@qty($s->received_qty)</x-table.td>
                        <x-table.td align="right" @class(['text-danger' => (float) $row['rejected'] > 0])>@qty($s->rejected_qty)</x-table.td>
                        <x-table.td align="right">@qty($row['in_production'])</x-table.td>
                        <x-table.td align="right" class="font-semibold">@qty($row['available'])</x-table.td>
                        <x-table.td class="text-xs">@foreach (collect($holders)->where('stage_id', $s->stage_id) as $h)<div>{{ $h['worker'] }}: @qty($h['pending'])</div>@endforeach</x-table.td>
                    </tr>
                @endforeach
                <tr><x-table.td colspan="8" class="text-sm">{{ __('Released to store:') }} <span class="font-semibold">@qty($ptc->released_qty) {{ $unit }}</span>@if ((float) $ptc->merged_out_qty) · {{ __('moved to other PTCs:') }} @qty($ptc->merged_out_qty)@endif @if ($ptc->outputLot) · {{ __('output lot') }} <a href="{{ route('inventory.lots.show', $ptc->outputLot) }}" wire:navigate class="font-mono text-link hover:underline">{{ $ptc->outputLot->lot_number }}</a>@endif</x-table.td></tr>
            </x-table>
        </x-card>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($ptc->isActive())
                @can('production_transactions.create')
                    <x-card :title="__('Record a transaction')">
                        <form wire:submit="record" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
<x-form-errors :for="['contractor_id', 'date', 'employee_id', 'from_stock', 'good', 'material_variant_id', 'over_reason', 'ptc_stage_id', 'quantity', 'rejected', 'tx_reason', 'type', 'worker_type']" />
                            <x-select :label="__('Transaction')" wire:model.live="type" :options="['material_issue' => 'Material Issue', 'extra_issue' => 'Extra Issue (reason)', 'stage_issue' => 'Stage Issue', 'stage_receive' => 'Stage Receive', 'reject' => 'Reject at stage', 'release' => 'Release to store', 'skip' => 'Skip optional stage']" />
                            @if ($type !== 'release')
                                <x-select :label="__('Stage')" wire:model="ptc_stage_id" :options="$stages->mapWithKeys(fn ($s) => [$s->id => $s->sequence.'. '.$s->stage->name])" :placeholder="$type === 'material_issue' ? 'Any' : 'Choose…'" />
                            @endif
                            @if (in_array($type, ['material_issue', 'extra_issue', 'stage_issue', 'stage_receive'], true))
                                <x-select :label="__('Worker')" wire:model.live="worker_type" :options="['employee' => __('Employee'), 'contractor' => __('Contractor or maker')]" />
                                @if ($worker_type === 'employee')
                                    <x-select :label="__('Employee')" wire:model="employee_id" :options="$employees" :placeholder="__('Choose…')" />
                                @else
                                    <x-select :label="__('Contractor')" wire:model="contractor_id" :options="$contractors" :placeholder="__('Choose…')" />
                                @endif
                            @endif
                            @if (in_array($type, ['material_issue', 'extra_issue'], true))
                                <x-select :label="__('Material')" wire:model="material_variant_id" :options="$materialOptions" :placeholder="__('Choose…')" class="lg:col-span-2" />
                            @endif
                            @if ($type === 'stage_receive')
                                <x-input :label="__('Good')" type="number" step="any" min="0" wire:model="good" />
                                <x-input :label="__('Rejected')" type="number" step="any" min="0" wire:model="rejected" />
                                <x-input :label="__('Over-output reason (needs approval)')" wire:model="over_reason" />
                            @elseif ($type !== 'skip')
                                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="quantity" />
                            @endif
                            @if ($type === 'stage_issue')
                                <x-checkbox wire:model="from_stock" :label="__('Take from stock (first stage)')" />
                            @endif
                            @if (in_array($type, ['extra_issue', 'stage_receive', 'reject', 'skip'], true))
                                <x-input :label="$type === 'stage_receive' ? 'Rejection reason' : 'Reason'" wire:model="tx_reason" class="lg:col-span-2" />
                            @endif
                            <x-date-input :label="__('Date')" wire:model="date" />
                            <div class="flex items-end"><x-button type="submit">{{ __('Record') }}</x-button></div>
                        </form>
                    </x-card>
                @endcan
            @endif

            @if (! $ptc->isDraft())
                <x-card :title="__('Material')" :description="__('Issued = consumed + returned + wastage + still held. Expected use is the BOM for the pieces produced.')" :padding="false">
                    <x-table :empty="__('No material on this PTC.')">
                        <x-slot:head><x-table.th>{{ __('Material') }}</x-table.th><x-table.th align="right">{{ __('Expected') }}</x-table.th><x-table.th align="right">{{ __('Issued') }}</x-table.th><x-table.th align="right">{{ __('Extra') }}</x-table.th><x-table.th align="right">{{ __('Consumed') }}</x-table.th><x-table.th align="right">{{ __('Returned') }}</x-table.th><x-table.th align="right">{{ __('Wastage') }}</x-table.th><x-table.th align="right">{{ __('Held') }}</x-table.th><x-table.th align="right">{{ __('Variance') }}</x-table.th></x-slot:head>
                        @foreach ($reconciliation as $r)
                            <tr wire:key="rc-{{ $r['variant_id'] }}">
                                <x-table.td>{{ $variantNames[$r['variant_id']]?->fullLabel() }}</x-table.td>
                                <x-table.td align="right">@qty($r['expected'])</x-table.td><x-table.td align="right">@qty($r['issued'])</x-table.td><x-table.td align="right">@qty($r['extra'])</x-table.td>
                                <x-table.td align="right">@qty($r['consumed'])</x-table.td><x-table.td align="right">@qty($r['returned'])</x-table.td><x-table.td align="right">@qty($r['wastage'])</x-table.td>
                                <x-table.td align="right" class="font-semibold">@qty($r['held'])</x-table.td>
                                <x-table.td align="right" @class(['text-danger' => (float) $r['variance'] > 0])>@qty($r['variance'])</x-table.td>
                            </tr>
                        @endforeach
                    </x-table>
                    @if ($heldMaterial->isNotEmpty() && $ptc->isActive())
                        @can('production_transactions.create')
                            <div class="border-t border-line p-4">
                                <h3 class="mb-2 text-sm font-semibold">{{ __('Return unused material or record wastage') }}</h3>
                                <div class="space-y-2">
                                    @foreach ($heldMaterial as $key => $h)
                                        <div wire:key="h-{{ $key }}" class="flex flex-wrap items-end gap-2 text-sm">
                                            <span class="min-w-48">{{ $variantNames[$h['item_variant_id']]?->fullLabel() }} · {{ __('lot') }} {{ $h['lot_id'] }} · {{ __('held') }} @qty($h['quantity'])</span>
                                            <input type="number" step="any" min="0" wire:model="held.{{ $key }}" aria-label="{{ __('Quantity') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                                            <x-button size="sm" variant="secondary" wire:click="returnHeld('{{ $key }}', 'return')">{{ __('Return to store') }}</x-button>
                                            <x-button size="sm" variant="ghost" wire:click="returnHeld('{{ $key }}', 'waste')">{{ __('Wastage') }}</x-button>
                                            @error("held.$key") <span class="text-xs text-danger">{{ $message }}</span> @enderror
                                        </div>
                                    @endforeach
                                    <x-input :label="__('Reason (required for wastage)')" wire:model="tx_reason" class="max-w-md" />
                                </div>
                            </div>
                        @endcan
                    @endif
                </x-card>
            @endif

            <x-card :title="__('Timeline')" :padding="false">
                <x-table :empty="__('No transactions yet.')">
                    <x-slot:head><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('Transaction') }}</x-table.th><x-table.th>{{ __('Stage') }}</x-table.th><x-table.th>{{ __('Worker') }}</x-table.th><x-table.th>{{ __('Item / lot') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th>@can('cost.view')<x-table.th align="right">{{ __('Amount') }}</x-table.th>@endcan<x-table.th>{{ __('Reason · by') }}</x-table.th></x-slot:head>
                    @foreach ($transactions as $t)
                        <tr wire:key="tx-{{ $t->id }}">
                            <x-table.td>@date($t->transaction_date)</x-table.td>
                            <x-table.td class="font-medium">{{ $t->label() }}</x-table.td>
                            <x-table.td>{{ $t->ptcStage?->stage->name }}</x-table.td>
                            <x-table.td>{{ $t->workerName() }}</x-table.td>
                            <x-table.td class="text-xs">{{ $t->variant->sku }}@if ($t->lot) · {{ $t->lot->lot_number }}@endif</x-table.td>
                            <x-table.td align="right">@qty($t->quantity)</x-table.td>
                            @can('cost.view')<x-table.td align="right">@if ($t->amount !== null)@money($t->amount)@endif</x-table.td>@endcan
                            <x-table.td class="text-xs">{{ $t->reason }} · {{ $t->creator?->name }}
                                @if ($t->type === 'stage_issue' && auth()->user()->can('ptcs.print'))
                                    <a href="{{ route('production.ptcs.slip', [$ptc, $t]) }}" target="_blank" class="ms-1 inline-flex items-center gap-1 text-link hover:underline"><x-icon name="printer" class="size-3.5" />{{ __('Slip') }}</a>
                                @endif
                            </x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$ptc" :key="'a-'.$ptc->id" /></x-card>
        </div>

        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Route')" :value="$ptc->route->name" />
                    <x-people::detail :label="__('Stages')" :value="($ptc->startStage?->name ?? 'first').' → '.($ptc->endStage?->name ?? 'last')" />
                    <x-people::detail :label="__('Order line')">@if ($ptc->orderLine)<a href="{{ route('sales.orders.show', $ptc->orderLine->sales_order_id) }}" wire:navigate class="text-link hover:underline">{{ $ptc->orderLine->order->number }}</a>@else {{ __('For stock') }} @endif</x-people::detail>
                    @if ($ptc->parent) <x-people::detail :label="__('Parent PTC')"><a href="{{ route('production.ptcs.show', $ptc->parent) }}" wire:navigate class="font-mono text-link hover:underline">{{ $ptc->parent->number }}</a> · @qty($ptc->parent_qty)</x-people::detail> @endif
                    <x-people::detail :label="__('Responsible')" :value="$ptc->responsible?->name" />
                    <x-people::detail :label="__('Start · target')" :value="\App\Support\Format::date($ptc->start_date).' · '.\App\Support\Format::date($ptc->target_date)" />
                    <x-people::detail :label="__('Notes')" :value="$ptc->notes" />
                    @if ($ptc->close_reason) <x-people::detail :label="__('Close reason')" :value="$ptc->close_reason" /> @endif
                    @if ($ptc->cancel_reason) <x-people::detail :label="__('Cancel reason')" :value="$ptc->cancel_reason" /> @endif
                <x-custom-fields.details :model="$ptc" /></dl>
            </x-card>

            @if ($materials->isNotEmpty())
                <x-card :title="__('BOM copy (per piece)')">
                    <ul class="space-y-1 text-sm">@foreach ($materials as $m)<li>{{ $m->variant->fullLabel() }}: {{ rtrim(rtrim($m->per_unit, '0'), '.') }} @if ((float) $m->wastage_percent)<span class="text-xs text-subtle">{{ __('incl.') }} {{ $m->wastage_percent }}% {{ __('wastage') }}</span>@endif</li>@endforeach</ul>
                </x-card>
            @endif

            @can('cost.view')
                @if ($costs !== null && ! $ptc->isDraft())
                    <x-card :title="'Cost so far ('.base_currency().')'">
                        <dl class="grid gap-1 text-sm">
                            @foreach ($costs as $cat => $amount)<div class="flex justify-between"><dt>{{ $costCategories[$cat] ?? $cat }}</dt><dd class="tabular">@money($amount)</dd></div>@endforeach
                            <div class="flex justify-between border-t border-line pt-1 font-semibold"><dt>{{ __('Total charged') }}</dt><dd class="tabular">@money($total)</dd></div>
                            <div class="flex justify-between"><dt>{{ __('Not yet released') }}</dt><dd class="tabular">@money($pool)</dd></div>
                            @if ($ptc->outputLot?->unit_cost)<div class="flex justify-between"><dt>{{ __('Cost per released piece') }}</dt><dd class="tabular">@money($ptc->outputLot->unit_cost, null, 4)</dd></div>@endif
                        </dl>
                    </x-card>
                @endif
            @endcan

            <x-card :title="__('Children and merges')">
                <ul class="mb-3 space-y-1 text-sm">
                    @foreach ($ptc->children as $c)<li>{{ __('Child') }} <a href="{{ route('production.ptcs.show', $c) }}" wire:navigate class="font-mono text-link hover:underline">{{ $c->number }}</a> · @qty($c->planned_qty) <x-status :status="$c->status" /></li>@endforeach
                    @foreach ($links->where('type', '!=', 'child') as $l)<li class="text-xs">{{ ucfirst($l->type) }}: {{ $l->source->number }} → {{ $l->ptc->number }} · @qty($l->quantity) {{ __('at') }} {{ $l->stage?->name }}</li>@endforeach
                    @if ($ptc->children->isEmpty() && $links->where('type', '!=', 'child')->isEmpty())<li class="text-subtle">{{ __('None.') }}</li>@endif
                </ul>
                @if ($ptc->isActive())
                    @can('ptcs.create')
                        <form wire:submit="createChild" class="mb-4 grid gap-2 border-t border-line pt-3">
<x-form-errors :for="['child_qty', 'child_stage_id']" />
                            <h3 class="text-sm font-semibold">{{ __('New child PTC') }}</h3>
                            <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="child_qty" />
                            <x-select :label="__('Start stage')" wire:model="child_stage_id" :options="$stages->mapWithKeys(fn ($s) => [$s->stage_id => $s->stage->name])" :placeholder="__('Same as this PTC')" />
                            <x-button type="submit" size="sm" variant="secondary">{{ __('Create child') }}</x-button>
                        </form>
                    @endcan
                    @can('ptcs.edit')
                        <div class="grid gap-2 border-t border-line pt-3">
                            <h3 class="text-sm font-semibold">{{ __('Move waiting pieces') }}</h3>
                            <x-select :label="__('To PTC (same order, variant and route)')" wire:model="target_ptc_id" :options="$mergeTargets" :placeholder="__('Choose…')" />
                            <x-select :label="__('At stage')" wire:model="move_stage_id" :options="$stages->mapWithKeys(fn ($s) => [$s->stage_id => $s->stage->name])" :placeholder="__('Choose…')" />
                            <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="move_qty" />
                            <div class="flex gap-2">
                                <x-button size="sm" variant="secondary" wire:click="move('merge')" wire:confirm="{{ __('Merge these pieces into the other PTC?') }}">{{ __('Merge') }}</x-button>
                                <x-button size="sm" variant="ghost" wire:click="move('split')">{{ __('Move to child') }}</x-button>
                            </div>
                        </div>
                    @endcan
                @endif
            </x-card>

            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$ptc" :key="'n-'.$ptc->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$ptc" :key="'h-'.$ptc->id" /></x-card>
        </div>
    </div>
</div>
