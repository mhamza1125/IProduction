@php($r = $return)
<div>
    <x-page-header :title="'Delivery return '.$r->number" :description="$r->customer->name.' · '.$r->deliveryLine->variant->fullLabel().' · '.\App\Support\Format::qty($r->quantity).' · '.$r->reason" />
    <div class="mb-6 flex flex-wrap items-center gap-2">
        <x-document-actions :document="$r" :edit-route="route('delivery.returns.edit', $r)" :print-route="$r->isDraft() ? null : route('delivery.returns.print', $r)" />
        @if ($r->isDraft()) @can('delivery_returns.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan @endif
        @if ($r->isPosted()) @can('credit_notes.create') <x-button variant="secondary" :href="route('delivery.credit-notes.create', ['return' => $r->id])">{{ __('Credit note') }}</x-button> @endcan @endif
    </div>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($r->isPosted())
                <x-card :title="__('Inspection')" :description="'Waiting: '.\App\Support\Format::qty($r->uninspected()).' · restocked '.\App\Support\Format::qty($r->restocked_qty).' · rejected '.\App\Support\Format::qty($r->rejected_qty)">
                    @if ((float) $r->uninspected() > 0)
                        @can('delivery_returns.post')
                            <form wire:submit="inspect" class="grid gap-4 sm:grid-cols-4">
<x-form-errors />
                                <x-select :label="__('Decision')" wire:model.live="decision" :options="['restock' => 'Restock to Available', 'reject' => 'Rework, scrap or sell (to Rejections)']" class="sm:col-span-2" />
                                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="quantity" />
                                @if ($decision === 'restock')
                                    <x-select :label="__('At stage')" wire:model="stage_id" :options="$stages" :placeholder="__('Finished goods')" />
                                @else
                                    <x-input :label="__('Reason')" wire:model="inspect_reason" />
                                @endif
                                <div class="flex items-end"><x-button type="submit">{{ __('Record') }}</x-button></div>
                            </form>
                        @endcan
                    @else
                        <p class="text-sm text-subtle">{{ __('All returned pieces have been inspected.') }}</p>
                    @endif
                    @if ($rejections->isNotEmpty())
                        <ul class="mt-4 space-y-1 text-sm">@foreach ($rejections as $rj)<li>{{ __('Rejection') }} @module('production')<a href="{{ route('production.rejections.show', $rj) }}" wire:navigate class="font-mono text-link hover:underline">{{ $rj->number }}</a>@else<span class="font-mono">{{ $rj->number }}</span>@endmodule · @qty($rj->quantity) <x-status :status="$rj->status" /></li>@endforeach</ul>
                    @endif
                </x-card>
            @endif
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$r" :key="'a-'.$r->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Delivery')"><a href="{{ route('delivery.deliveries.show', $r->deliveryLine->delivery) }}" wire:navigate class="font-mono text-link hover:underline">{{ $r->deliveryLine->delivery->number }}</a> · {{ $r->deliveryLine->orderLine->order->number }}</x-people::detail>
                    @if ($r->invoiceLine) <x-people::detail :label="__('Invoice')"><a href="{{ route('delivery.invoices.show', $r->invoiceLine->invoice) }}" wire:navigate class="font-mono text-link hover:underline">{{ $r->invoiceLine->invoice->number }}</a></x-people::detail> @endif
                    <x-people::detail :label="__('Lot')"><a href="{{ route('inventory.lots.show', $r->lot) }}" wire:navigate class="font-mono text-link hover:underline">{{ $r->lot->lot_number }}</a></x-people::detail>
                    <x-people::detail :label="__('Return date')" :value="\App\Support\Format::date($r->return_date)" />
                    <x-people::detail :label="__('Replacement')" :value="$r->replacement_required ? 'Required: order line reopened' : 'Not required'" />
                    @can('cost.view') @if ($r->unit_cost !== null) <x-people::detail :label="'Unit cost ('.base_currency().')'" :value="\App\Support\Format::money($r->unit_cost, null, 4)" /> @endif @endcan
                    <x-people::detail :label="__('Notes')" :value="$r->notes" />
                    @foreach ($credits as $c) <x-people::detail :label="__('Credit note')"><a href="{{ route('delivery.credit-notes.show', $c) }}" wire:navigate class="font-mono text-link hover:underline">{{ $c->number }}</a></x-people::detail> @endforeach
                </dl>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$r" :key="'n-'.$r->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$r" :key="'h-'.$r->id" /></x-card>
        </div>
    </div>
</div>
