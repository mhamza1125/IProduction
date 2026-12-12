<div>
    <x-page-header :title="$process ? 'Edit '.$process->number : 'New material processing'" :description="__('Output cost = input cost + labor − recoverable value, shared over the outputs by quantity. Record the actual yield.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-input :label="__('Process')" wire:model="process_name" required class="lg:col-span-2" :placeholder="__('Cut thaan into pieces')" />
                <x-date-input :label="__('Date')" wire:model="process_date" required />
                <x-select :label="__('Worker')" wire:model.live="worker_type" :options="['employee' => 'Employee', 'contractor' => 'Contractor']" :placeholder="__('In-house, no labor charge')" />
                @if ($worker_type === 'employee') <x-select :label="__('Employee')" wire:model="employee_id" :options="$employees" :placeholder="__('Choose…')" /> @endif
                @if ($worker_type === 'contractor') <x-select :label="__('Contractor')" wire:model="contractor_id" :options="$contractors" :placeholder="__('Choose…')" /> @endif
                <x-input :label="'Labor / contractor cost ('.base_currency().')'" type="number" step="any" min="0" wire:model="labor_cost" />
                <x-input :label="'Recoverable value ('.base_currency().')'" type="number" step="any" min="0" wire:model="recoverable_value" :help="__('Off-cuts or scrap with resale value.')" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="sm:col-span-2" />
            </div>
        </x-card>

        <x-card :title="__('Inputs')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Material') }}</x-table.th><x-table.th>{{ __('Lot ID (optional') }})</x-table.th><x-table.th align="right">{{ __('Quantity') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($inputs as $i => $l)
                    <tr wire:key="in-{{ $i }}">
                        <x-table.td><x-select wire:model="inputs.{{ $i }}.item_variant_id" :options="$variants" :placeholder="__('Choose…')" aria-label="{{ __('Material') }}" /></x-table.td>
                        <x-table.td><x-input type="number" wire:model="inputs.{{ $i }}.lot_id" aria-label="{{ __('Lot') }}" :placeholder="__('FIFO')" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="inputs.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="remove('input', {{ $i }})" aria-label="{{ __('Remove') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="add('input')">{{ __('Add input') }}</x-button></div>
        </x-card>

        <x-card :title="__('Outputs')" :padding="false">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Material') }}</x-table.th><x-table.th align="right">{{ __('Expected') }}</x-table.th><x-table.th align="right">{{ __('Actual') }}</x-table.th><x-table.th>{{ __('Location') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($outputs as $i => $l)
                    <tr wire:key="out-{{ $i }}">
                        <x-table.td><x-select wire:model="outputs.{{ $i }}.item_variant_id" :options="$variants" :placeholder="__('Choose…')" aria-label="{{ __('Output') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="outputs.{{ $i }}.expected_qty" aria-label="{{ __('Expected') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="outputs.{{ $i }}.quantity" aria-label="{{ __('Actual') }}" /></x-table.td>
                        <x-table.td><x-select wire:model="outputs.{{ $i }}.location_id" :options="$locations" :placeholder="__('Main Store')" aria-label="{{ __('Location') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="remove('output', {{ $i }})" aria-label="{{ __('Remove') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="add('output')">{{ __('Add output') }}</x-button></div>
        </x-card>

        <x-card :title="__('Losses')" :padding="false">
            <x-table :empty="__('No losses recorded.')">
                <x-slot:head><x-table.th>{{ __('Type') }}</x-table.th><x-table.th align="right">{{ __('Quantity (input units') }})</x-table.th><x-table.th>{{ __('Reason') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($losses as $i => $l)
                    <tr wire:key="loss-{{ $i }}">
                        <x-table.td><x-select wire:model="losses.{{ $i }}.loss_type" :options="['wastage' => 'Wastage', 'rejected' => 'Rejected']" aria-label="{{ __('Type') }}" /></x-table.td>
                        <x-table.td><x-input type="number" step="any" min="0" wire:model="losses.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" /></x-table.td>
                        <x-table.td><x-input wire:model="losses.{{ $i }}.reason" aria-label="{{ __('Reason') }}" /></x-table.td>
                        <x-table.td><x-button size="sm" variant="ghost" icon="trash" wire:click="remove('loss', {{ $i }})" aria-label="{{ __('Remove') }}" /></x-table.td>
                    </tr>
                @endforeach
            </x-table>
            <div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="add('loss')">{{ __('Add loss') }}</x-button></div>
        </x-card>

        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$process ? route('production.processes.show', $process) : route('production.processes.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit" variant="secondary">{{ __('Save draft') }}</x-button>
            @can('material_processes.post') @can('material_processes.approve')
                <x-button type="button" wire:click="saveAndPost" wire:confirm="{{ __('Save, approve and post now? Stock moves and the labor cost is posted.') }}">{{ __('Save and post') }}</x-button>
            @endcan @endcan
        </div>
    </form>
</div>
