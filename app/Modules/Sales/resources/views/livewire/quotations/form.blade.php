<div>
    <x-page-header :title="$quotation ? __('Edit :number', ['number' => $quotation->label()]) : __('New quotation')" :description="__('Prices in the customer\'s currency. A quotation posts nothing; convert it to a sales order when the customer accepts.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Customer')" wire:model="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-date-input :label="__('Date')" wire:model="quote_date" required />
                <x-date-input :label="__('Valid until')" wire:model="valid_until" required />
                <x-input :label="__('Terms')" wire:model="terms" class="lg:col-span-4" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-4" />
            </div>
        </x-card>
        <x-card :title="__('Lines')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Qty') }}</x-table.th><x-table.th align="right">{{ __('Unit price') }}</x-table.th><x-table.th align="right">{{ __('Tax') }} %</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($lines as $i => $l)
                    <tr wire:key="ql-{{ $i }}">
                        <x-table.td><x-select wire:model="lines.{{ $i }}.item_variant_id" :options="$variants" :placeholder="__('Choose…')" aria-label="{{ __('Item') }}" /></x-table.td>
                        <x-table.td><x-input wire:model="lines.{{ $i }}.description" aria-label="{{ __('Description') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="lines.{{ $i }}.quantity" aria-label="{{ __('Qty') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="lines.{{ $i }}.unit_price" aria-label="{{ __('Unit price') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" max="100" wire:model="lines.{{ $i }}.tax_rate" aria-label="{{ __('Tax rate') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">{{ __('Add line') }}</x-button></div>
        </x-card>
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$quotation ? route('sales.quotations.show', $quotation) : route('sales.quotations.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
