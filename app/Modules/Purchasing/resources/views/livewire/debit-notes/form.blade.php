<div>
    <x-page-header :title="$note ? __('Edit :number', ['number' => $note->number]) : __('New debit note')" :description="__('Amounts are net of tax; the tax group reverses the input tax charged on the bill.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Vendor')" wire:model.live="vendor_id" :options="$vendors" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-select :label="__('Against bill')" wire:model="vendor_bill_id" :options="$bills" :placeholder="__('None (vendor credit)')" />
                <x-date-input :label="__('Date')" wire:model="note_date" required />
                <x-select :label="__('Purchase return')" wire:model="purchase_return_id" :options="$returns" :placeholder="__('None')" />
                <x-input :label="__('Reason')" wire:model="reason" required class="lg:col-span-3" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-4" />
            </div>
        </x-card>
        <x-card :title="__('Lines')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th>{{ __('Input tax to reverse') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($lines as $i => $l)
                    <tr wire:key="dnl-{{ $i }}">
                        <x-table.td><x-input wire:model="lines.{{ $i }}.description" aria-label="{{ __('Description') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="0.01" min="0" wire:model="lines.{{ $i }}.amount" aria-label="{{ __('Amount') }}" /></x-table.td>
                        <x-table.td><x-select wire:model="lines.{{ $i }}.tax_group_id" :options="$taxGroups" :placeholder="__('No tax')" aria-label="{{ __('Tax group') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">{{ __('Add line') }}</x-button></div>
        </x-card>
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$note ? route('purchasing.debit-notes.show', $note) : route('purchasing.debit-notes.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
