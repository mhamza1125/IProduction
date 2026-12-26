<div>
    <x-page-header :title="$order ? 'Edit '.$order->number : 'New purchase order'" />

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-5xl">
            <div class="grid gap-4 sm:grid-cols-4">
                <x-select :label="__('Vendor')" wire:model.live="vendor_id" :options="$vendors" :placeholder="__('Choose…')" required class="sm:col-span-2" />
                <x-date-input :label="__('Order date')" wire:model="order_date" required />
                <x-date-input :label="__('Expected date')" wire:model="expected_date" />
                <x-input :label="__('Payment terms')" wire:model="payment_terms" class="sm:col-span-2" />
                <x-input :label="__('Notes')" wire:model="notes" class="sm:col-span-2" />
            </div>
                    <x-custom-fields.inputs entity="purchase_order" class="mt-4" />
</x-card>

        <x-card :title="__('Lines')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Item') }}</th><th class="px-3 py-2 text-start">{{ __('Stage (part-made') }})</th>
                            <th class="px-3 py-2 text-end">{{ __('Qty') }}</th><th class="px-3 py-2 text-start">{{ __('Unit') }}</th><th class="px-3 py-2 text-end">{{ __('Rate') }} ({{ base_currency() }})</th>
                            <th class="px-3 py-2 text-end">{{ __('Amount') }}</th><th class="px-3 py-2 text-start">{{ __('Expected') }}</th><th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $i => $line)
                            <tr wire:key="pol-{{ $i }}" class="align-top">
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.item_variant_id" x-on:change="$fillLineDefault($event, 'Rate'); $fillLineUnit($event)" aria-label="{{ __('Item') }}" class="w-72 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($variants as $variant) <option value="{{ $variant->id }}" data-default="{{ $rates[$variant->id] ?? '' }}" data-unit="{{ $variant->item->purchase_unit_id ?? $variant->item->stock_unit_id }}">{{ $variant->fullLabel() }}</option> @endforeach
                                    </select>
                                    @error("lines.$i.item_variant_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    <input type="text" wire:model="lines.{{ $i }}.description" placeholder="{{ __('Description (optional)') }}" aria-label="{{ __('Description') }}" class="mt-1 block w-72 rounded-md border-0 py-1 text-xs ring-1 ring-line bg-surface">
                                </td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.stage_id" aria-label="{{ __('Stage') }}" class="w-32 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"><option value="">—</option>@foreach ($stages as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.unit_id" aria-label="{{ __('Unit') }}" class="w-24 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">@foreach ($units as $id => $s)<option value="{{ $id }}">{{ $s }}</option>@endforeach</select></td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.rate" aria-label="{{ __('Rate') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.rate") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                <td class="px-3 py-2 text-end tabular">{{ is_numeric($line['quantity']) && is_numeric($line['rate']) ? \App\Support\Format::money(\App\Support\Decimal::mul($line['quantity'], $line['rate'])) : '' }}</td>
                                <td class="px-3 py-2"><x-date-input wire:model="lines.{{ $i }}.expected_date" class="w-32" /></td>
                                <td class="px-3 py-2 text-end"><button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add line') }}</x-button>
                <span class="text-sm font-semibold">{{ __('Total') }} {{ base_currency() }} {{ \App\Support\Format::money($total) }}</span>
                <x-button variant="secondary" :href="$order ? route('purchasing.orders.show', $order) : route('purchasing.orders.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save draft') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
