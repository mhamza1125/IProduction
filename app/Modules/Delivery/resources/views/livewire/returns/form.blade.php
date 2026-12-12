<div>
    <x-page-header :title="$return ? 'Edit '.$return->number : 'New delivery return'" :description="__('Returned goods come back in Returned status for inspection. A replacement reopens the order line.')" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select :label="__('Customer')" wire:model.live="customer_id" :options="$customers" :placeholder="__('Choose…')" required />
                <x-select :label="__('Delivery line')" wire:model.live="delivery_line_id" :options="$lines" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-select :label="__('Lot')" wire:model="lot_id" :options="$lots" :placeholder="__('First lot of the line')" />
                <x-input :label="__('Quantity')" type="number" step="any" min="0" wire:model="quantity" required />
                <x-date-input :label="__('Return date')" wire:model="return_date" required />
                <x-input :label="__('Reason')" wire:model="reason" required class="lg:col-span-2" />
                <x-checkbox wire:model="replacement_required" :label="__('Replacement required (reopens the order line)')" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$return ? route('delivery.returns.show', $return) : route('delivery.returns.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
        </x-card>
    </form>
</div>
