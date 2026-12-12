<div>
    <x-page-header :title="$job ? 'Edit '.$job->number : 'New contractor job'" :description="__('Output lines are paid at the agreed rate for accepted pieces. Expected material is used to reconcile what the contractor holds.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-select :label="__('Contractor')" wire:model="contractor_id" :options="$contractors" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-date-input :label="__('Job date')" wire:model="job_date" required />
                <x-date-input :label="__('Due date')" wire:model="due_date" />
                <x-select :label="__('Sales order line')" wire:model="sales_order_line_id" :options="$orderLines" :placeholder="__('None')" class="lg:col-span-2" />
                <x-textarea :label="__('Notes')" wire:model="notes" class="lg:col-span-2" rows="2" />
            </div>
        </x-card>
        <x-card :title="__('Output')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Stage') }}</x-table.th><x-table.th align="right">{{ __('Agreed qty') }}</x-table.th><x-table.th align="right">{{ __('Rate') }} ({{ base_currency() }})</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($lines as $i => $l)
                    <tr wire:key="jl-{{ $i }}">
                        <x-table.td><x-select wire:model="lines.{{ $i }}.item_variant_id" :options="$variants" :placeholder="__('Choose…')" aria-label="{{ __('Item') }}" /></x-table.td>
                        <x-table.td><x-select wire:model="lines.{{ $i }}.stage_id" :options="$stages" :placeholder="__('Finished')" aria-label="{{ __('Stage') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="lines.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="lines.{{ $i }}.rate" aria-label="{{ __('Rate') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeLine({{ $i }})" aria-label="{{ __('Remove line') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addLine">{{ __('Add output') }}</x-button></div>
        </x-card>
        <x-card :title="__('Expected material use')" :padding="false">
            <x-table :empty="__('No material supplied by the company.')">
                <x-slot:head><x-table.th>{{ __('Material') }}</x-table.th><x-table.th align="right">{{ __('Expected for the whole job') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($materials as $i => $m)
                    <tr wire:key="jm-{{ $i }}">
                        <x-table.td><x-select wire:model="materials.{{ $i }}.item_variant_id" :options="$variants" :placeholder="__('Choose…')" aria-label="{{ __('Material') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="materials.{{ $i }}.expected_qty" aria-label="{{ __('Expected quantity') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeMaterial({{ $i }})" aria-label="{{ __('Remove material') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="addMaterial">{{ __('Add material') }}</x-button></div>
        </x-card>
        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$job ? route('production.jobs.show', $job) : route('production.jobs.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
