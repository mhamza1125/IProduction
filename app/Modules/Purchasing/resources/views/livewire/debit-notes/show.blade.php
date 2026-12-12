<div>
    <x-page-header :title="__('Debit note :number', ['number' => $note->number])" :description="$note->vendor->name.' · '.\App\Support\Format::date($note->note_date).' · '.$note->reason">
        <x-status :status="$note->status" />
    </x-page-header>
    <div class="mb-6 flex flex-wrap items-center gap-2">
        <x-document-actions :document="$note" :edit-route="route('purchasing.debit-notes.edit', $note)" />
        @if ($note->isDraft()) @can('debit_notes.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete draft?') }}">{{ __('Delete') }}</x-button> @endcan @endif
    </div>
    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('Lines')" :padding="false" class="lg:col-span-2">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th align="right">{{ __('Tax') }}</x-table.th></x-slot:head>
                @foreach ($lines as $l)
                    <tr wire:key="dl-{{ $l->id }}"><x-table.td>{{ $l->description }}</x-table.td><x-table.td align="right">@money($l->amount)</x-table.td><x-table.td align="right">@money($l->tax_amount)</x-table.td></tr>
                @endforeach
                <tr class="bg-sunken font-medium"><x-table.td>{{ __('Total') }}</x-table.td><x-table.td align="right">@money($note->subtotal)</x-table.td><x-table.td align="right">@money($note->tax_total)</x-table.td></tr>
            </x-table>
            <dl class="grid grid-cols-2 gap-2 p-4 text-sm">
                <dt class="text-subtle">{{ __('Total') }}</dt><dd class="text-end">@money($note->total)</dd>
                <dt class="text-subtle">{{ __('Set against bills') }}</dt><dd class="text-end">@money($note->applied_amount)</dd>
                <dt class="text-subtle">{{ __('Refunded') }}</dt><dd class="text-end">@money($note->refunded_amount)</dd>
                <dt class="font-medium">{{ __('Open') }}</dt><dd class="text-end font-medium">@money($note->unapplied())</dd>
            </dl>
        </x-card>
        @if ($note->isPosted() && (float) $note->unapplied() > 0)
            @can('debit_notes.post')
                <x-card :title="__('Use the open amount')">
                    <form wire:submit="applyToBill" class="space-y-3">
<x-form-errors :for="['apply_bill_id', 'apply_amount']" />
                        <x-select :label="__('Bill')" wire:model="apply_bill_id" :options="$openBills" :placeholder="__('Choose…')" />
                        <x-input :label="__('Amount')" type="number" step="0.01" min="0" wire:model="apply_amount" />
                        <x-button type="submit" size="sm">{{ __('Set against bill') }}</x-button>
                    </form>
                    <form wire:submit="refund" class="mt-6 space-y-3 border-t border-line pt-4">
<x-form-errors :for="['refund_account_id', 'refund_amount', 'refund_date']" />
                        <x-select :label="__('Refund received in')" wire:model="refund_account_id" :options="$accounts" :placeholder="__('Choose…')" />
                        <x-input :label="__('Amount')" type="number" step="0.01" min="0" wire:model="refund_amount" />
                        <x-date-input :label="__('Date')" wire:model="refund_date" />
                        <x-button type="submit" size="sm" variant="secondary">{{ __('Record refund') }}</x-button>
                    </form>
                </x-card>
            @endcan
        @endif
    </div>
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <livewire:core::shared.attachments :model="$note" />
        <livewire:core::shared.notes :model="$note" />
    </div>
    <div class="mt-6"><livewire:core::shared.activity-history :model="$note" /></div>
</div>
