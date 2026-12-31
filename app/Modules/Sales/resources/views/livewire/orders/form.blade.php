<div>
    <x-page-header :title="$order ? 'Edit '.$order->number : 'New sales order'" :description="$order && ! $order->isDraft() ? 'Approved order: quantities cannot go below what was delivered; lines with stock activity cannot be removed.' : null" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-5xl">
            <div class="grid gap-4 sm:grid-cols-4">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="sm:col-span-2" :disabled="$order && ! $order->isDraft()" />
                <x-date-input :label="__('Order date')" wire:model="order_date" required />
                <x-date-input :label="__('Due date')" wire:model="due_date" />
                <x-input :label="__('Customer PO no.')" wire:model="customer_po_number" />
                <x-input :label="__('Payment terms')" wire:model="payment_terms" />
                <x-input :label="__('Currency')" :value="$currency" disabled :help="__('From the customer.')" />
                <x-checkbox wire:model="sells_rejected_stock" :label="__('Sale of rejected stock')" :help="__('Delivered from Rejected status; separate revenue.')" />
                <x-textarea :label="__('Shipping address')" wire:model="shipping_address" rows="2" class="sm:col-span-2" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="sm:col-span-2" />
            </div>
                    <x-custom-fields.inputs entity="sales_order" class="mt-4" />
</x-card>
        <x-card :title="__('Add by size')" :description="__('Choose a product and type a quantity under each size; one order line per size is added at its usual price.')" class="mb-4">
            <div class="flex flex-wrap items-end gap-3">
                <x-select :label="__('Product')" wire:model.live="matrixItemId" :options="$matrixItems" :placeholder="__('Choose…')" class="w-72" />
                @foreach ($matrixVariants as $variant)
                    <label class="grid gap-1 text-center" wire:key="mx-{{ $variant->id }}">
                        <span class="text-xs font-semibold text-muted">{{ $variant->label !== '' ? $variant->label : $variant->sku }}</span>
                        <input type="number" step="any" min="0" wire:model="matrixQty.{{ $variant->id }}" x-on:keydown.enter.prevent="$wire.addMatrixLines()" aria-label="{{ __('Quantity') }} {{ $variant->label }}"
                               class="w-20 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                    </label>
                @endforeach
                @if ($matrixVariants->isNotEmpty())
                    <x-button type="button" variant="secondary" wire:click="addMatrixLines" icon="plus">{{ __('Add to order') }}</x-button>
                @endif
            </div>
            @error('matrix') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
        </x-card>

        <x-card :title="__('Lines')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr><th class="px-3 py-2 text-start">{{ __('Item') }}</th><th class="px-3 py-2 text-end">{{ __('Qty') }}</th><th class="px-3 py-2 text-end">{{ __('Unit price') }} ({{ $currency }})</th><th class="px-3 py-2 text-end">{{ __('Tax') }} %</th><th class="px-3 py-2 text-end">{{ __('Line total') }}</th><th class="px-3 py-2 text-start">{{ __('Due') }}</th><th class="px-3 py-2"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $i => $line)
                            <tr wire:key="sol-{{ $i }}-{{ $line['id'] ?? 'n' }}" class="align-top">
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $i }}.item_variant_id" x-on:change="$fillLineDefault($event, 'Unit price')" aria-label="{{ __('Item') }}" class="w-80 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('Choose…') }}</option>@foreach ($variants as $variant)<option value="{{ $variant->id }}" data-default="{{ $prices[$variant->id] ?? '' }}">{{ $variant->fullLabel() }}</option>@endforeach
                                    </select>
                                    @error("lines.$i.item_variant_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    <input type="text" wire:model="lines.{{ $i }}.description" placeholder="{{ __('Description (optional)') }}" aria-label="{{ __('Description') }}" class="mt-1 block w-80 rounded-md border-0 py-1 text-xs ring-1 ring-line bg-surface">
                                </td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $i }}.unit_price" aria-label="{{ __('Unit price') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.unit_price") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.tax_rate" aria-label="{{ __('Tax rate') }}" class="w-16 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></td>
                                <td class="px-3 py-2 text-end tabular">{{ is_numeric($line['quantity']) && is_numeric($line['unit_price']) ? \App\Support\Format::money(\App\Support\Decimal::mul($line['quantity'], $line['unit_price'])) : '' }}</td>
                                <td class="px-3 py-2"><x-date-input wire:model="lines.{{ $i }}.due_date" class="w-32" /></td>
                                <td class="px-3 py-2 text-end"><button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add line') }}</x-button>
                <span class="text-sm font-semibold">{{ __('Total') }} {{ $currency }} {{ \App\Support\Format::money($total) }}</span>
                <x-button variant="secondary" :href="$order ? route('sales.orders.show', $order) : route('sales.orders.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
