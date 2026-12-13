@php($inv = $invoice)
<div>
    <x-page-header :title="'Invoice '.$inv->number" :description="$inv->customer->name.' · '.\App\Support\Format::date($inv->invoice_date).($inv->due_date ? ' · due '.\App\Support\Format::date($inv->due_date) : '')" />
    <div class="mb-6 flex flex-wrap items-center gap-2">
        <x-document-actions :document="$inv" :edit-route="route('delivery.invoices.edit', $inv)" :print-route="$inv->isDraft() ? null : route('delivery.invoices.print', $inv)" />
        @if ($inv->isDraft()) @can('invoices.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan @endif
        @if ($inv->isPosted()) @can('credit_notes.create') <x-button variant="secondary" :href="route('delivery.credit-notes.create', ['invoice' => $inv->id])">{{ __('Credit note') }}</x-button> @endcan @endif
    </div>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :title="__('Lines')" :padding="false">
                <x-table>
                    <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Delivery · order') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Price') }}</x-table.th><x-table.th align="right">{{ __('Discount') }}</x-table.th><x-table.th align="right">{{ __('Tax') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th></x-slot:head>
                    @foreach ($inv->lines as $l)
                        <tr wire:key="il-{{ $l->id }}">
                            <x-table.td wide>{{ $l->variant->fullLabel() }}@if ($l->description)<div class="text-xs text-subtle">{{ $l->description }}</div>@endif</x-table.td>
                            <x-table.td class="font-mono text-xs">{{ $l->deliveryLine->delivery->number }} · {{ $l->orderLine->order->number }}</x-table.td>
                            <x-table.td align="right">@qty($l->quantity)</x-table.td>
                            <x-table.td align="right">@money($l->unit_price, null, 4)@if (\App\Support\Decimal::compare($l->unit_price, $l->order_price) !== 0)<div class="text-xs text-warning">{{ __('order') }} @money($l->order_price, null, 4)</div>@endif</x-table.td>
                            <x-table.td align="right">@if ($l->discount)@money($l->discount)@endif</x-table.td>
                            <x-table.td align="right">@if ($l->tax_rate !== null){{ (float) $l->tax_rate }}% · @money($l->tax_amount)@else <span class="text-subtle">{{ __('none') }}</span>@endif</x-table.td>
                            <x-table.td align="right">@money($l->amount)</x-table.td>
                        </tr>
                    @endforeach
                    <tr><x-table.td colspan="6" align="right">{{ __('Subtotal') }}</x-table.td><x-table.td align="right">@money($inv->subtotal)</x-table.td></tr>
                    @if ((float) $inv->discount_total)<tr><x-table.td colspan="6" align="right">{{ __('Discount') }}</x-table.td><x-table.td align="right">−@money($inv->discount_total)</x-table.td></tr>@endif
                    @if ((float) $inv->tax_total)<tr><x-table.td colspan="6" align="right">{{ __('Tax') }}</x-table.td><x-table.td align="right">@money($inv->tax_total)</x-table.td></tr>@endif
                    <tr class="font-semibold"><x-table.td colspan="6" align="right">{{ __('Total') }}</x-table.td><x-table.td align="right">@money($inv->total, $inv->currency_code)</x-table.td></tr>
                </x-table>
            </x-card>
            <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$inv" :key="'a-'.$inv->id" /></x-card>
        </div>
        <div class="space-y-6">
            @if ($inv->isPosted())
                <x-card :title="__('Balance')">
                    <p class="text-2xl font-semibold tabular">@money($inv->balance(), $inv->currency_code)</p>
                    <ul class="mt-3 space-y-1 text-sm">
                        @forelse ($inv->allocations as $a)<li>{{ $a->source instanceof \App\Modules\Delivery\Models\CreditNote ? 'Credit note' : 'Receipt' }} {{ $a->source?->number }} · @date($a->allocation_date) · @money($a->amount)</li>@empty<li class="text-subtle">{{ __('Nothing received or credited yet.') }}</li>@endforelse
                    </ul>
                    @if ($credits->isNotEmpty() && (float) $inv->balance() > 0)
                        @can('credit_notes.post')
                            <form wire:submit="applyCredit" class="mt-4 grid gap-2 border-t border-line pt-3">
<x-form-errors :for="['credit_amount', 'credit_note_id']" />
                                <x-select :label="__('Apply customer credit')" wire:model="credit_note_id" :options="$credits" :placeholder="__('Choose…')" />
                                <x-input :label="__('Amount')" type="number" step="any" min="0" wire:model="credit_amount" />
                                <x-button type="submit" size="sm" variant="secondary">{{ __('Apply') }}</x-button>
                            </form>
                        @endcan
                    @endif
                </x-card>
            @endif
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Customer')"><a href="{{ route('people.customers.show', $inv->customer_id) }}" wire:navigate class="text-link hover:underline">{{ $inv->customer->label() }}</a></x-people::detail>
                    <x-people::detail :label="__('Currency')" :value="$inv->currency_code" />
                    <x-people::detail :label="__('Payment terms')" :value="$inv->payment_terms" />
                    <x-people::detail :label="__('Notes')" :value="$inv->notes" />
                    @if ($inv->cancel_reason) <x-people::detail :label="__('Cancel reason')" :value="$inv->cancel_reason" /> @endif
                <x-custom-fields.details :model="$invoice" /></dl>
            </x-card>
            <x-card :title="__('Shipping details')" :description="__('Printed on the commercial invoice. Can be completed after posting.')">
                @if (! $inv->isCancelled())
                    @can('invoices.edit') <x-slot:actions><x-button variant="secondary" size="sm" wire:click="editShipping">{{ __('Edit') }}</x-button></x-slot:actions> @endcan
                @endif
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Incoterm')" :value="$inv->incoterm ? trim($inv->incoterm.' '.$inv->incoterm_place) : null" />
                    <x-people::detail :label="__('Port of loading → discharge')" :value="($inv->port_of_loading || $inv->port_of_discharge) ? ($inv->port_of_loading ?: '—').' → '.($inv->port_of_discharge ?: '—') : null" />
                    <x-people::detail :label="__('Vessel / flight · container')" :value="collect([$inv->vessel_flight, $inv->container_no])->filter()->implode(' · ') ?: null" />
                    <x-people::detail :label="__('BL / AWB')" :value="$inv->bl_awb_no ? $inv->bl_awb_no.($inv->bl_awb_date ? ' · '.\App\Support\Format::date($inv->bl_awb_date) : '') : null" />
                    @foreach (regional()->pack()->exportFields() as $field)
                        @php($packValue = $inv->export_fields[$field->key] ?? null)
                        <x-people::detail :label="$field->label" :value="$packValue !== null && $field->type === 'date' ? \App\Support\Format::date($packValue) : $packValue" />
                    @endforeach
                </dl>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$inv" :key="'n-'.$inv->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$inv" :key="'h-'.$inv->id" /></x-card>
        </div>
    </div>

    <x-modal wire:model="showShipping" :title="__('Shipping details')" maxWidth="2xl">
        <form wire:submit="saveShipping" id="shipping-form" class="grid gap-4 sm:grid-cols-2" data-save-shortcut>
<x-form-errors :for="['shipping']" />
            <x-select :label="__('Incoterm')" wire:model="shipping.incoterm" :options="\App\Modules\Delivery\Models\Invoice::INCOTERMS" :placeholder="__('None')" />
            <x-input :label="__('Named place')" wire:model="shipping.incoterm_place" :help="__('e.g. FOB Karachi, CIF Hamburg')" />
            <x-input :label="__('Port of loading')" wire:model="shipping.port_of_loading" />
            <x-input :label="__('Port of discharge')" wire:model="shipping.port_of_discharge" />
            <x-input :label="__('Final destination')" wire:model="shipping.final_destination" />
            <x-input :label="__('Vessel / flight')" wire:model="shipping.vessel_flight" />
            <x-input :label="__('Container no.')" wire:model="shipping.container_no" />
            <x-input :label="__('BL / AWB no.')" wire:model="shipping.bl_awb_no" />
            <x-date-input :label="__('BL / AWB date')" wire:model="shipping.bl_awb_date" />
            @foreach (regional()->pack()->exportFields() as $field)
                @if ($field->type === 'date')
                    <x-date-input :label="$field->label" wire:model="shipping.export_fields.{{ $field->key }}" :help="$field->help" />
                @else
                    <x-input :label="$field->label" wire:model="shipping.export_fields.{{ $field->key }}" :help="$field->help" />
                @endif
            @endforeach
            <x-textarea :label="__('Consignee')" wire:model="shipping.consignee" rows="3" :help="__('Leave empty if it is the buyer.')" />
            <x-textarea :label="__('Notify party')" wire:model="shipping.notify_party" rows="3" />
            <x-textarea :label="__('Shipping marks')" wire:model="shipping.shipping_marks" rows="2" class="sm:col-span-2" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="shipping-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
