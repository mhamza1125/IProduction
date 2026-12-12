<div>
    <x-page-header :title="$note ? 'Edit '.$note->number : 'New credit note'" :description="__('Reduces what the customer owes, in their currency. Linked to an invoice, it reduces that invoice\'s balance; any rest stays as customer credit.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-select :label="__('Invoice')" wire:model="invoice_id" :options="$invoices" :placeholder="__('None (customer credit)')" />
                <x-date-input :label="__('Date')" wire:model="credit_date" required />
                <x-input :label="__('Reason')" wire:model="reason" required class="lg:col-span-2" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-2" />
                <x-checkbox wire:model="prices_include_tax" :label="__('Amounts include tax')" />
            </div>
        </x-card>
        <x-card :title="__('Lines')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th>@if ($taxGroups->isNotEmpty())<x-table.th>{{ __('Tax group') }}</x-table.th>@endif<x-table.th align="right">{{ __('Tax') }} %</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($lines as $i => $l)
                    <tr wire:key="cl-{{ $i }}">
                        <x-table.td><x-input wire:model="lines.{{ $i }}.description" aria-label="{{ __('Description') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="lines.{{ $i }}.amount" aria-label="{{ __('Amount') }}" /></x-table.td>
                        @if ($taxGroups->isNotEmpty())<x-table.td><x-select wire:model="lines.{{ $i }}.tax_group_id" :options="$taxGroups" :placeholder="__('No tax / flat rate')" aria-label="{{ __('Tax group') }}" /></x-table.td>@endif
                        <x-table.td><x-input type="number" step="any" min="0" max="100" wire:model="lines.{{ $i }}.tax_rate" :placeholder="__('none')" aria-label="{{ __('Tax rate') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">{{ __('Add line') }}</x-button></div>
        </x-card>
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$note ? route('delivery.credit-notes.show', $note) : route('delivery.credit-notes.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
