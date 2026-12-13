<div>
    <x-page-header :title="$ptc ? 'Edit '.$ptc->number : 'New PTC'" :description="__('One PTC tracks one variant. Approving it copies the route and BOM and creates the output lot.')" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select :label="__('Item to make')" wire:model.live="item_variant_id" :options="$variants" :placeholder="__('Choose…')" required class="lg:col-span-2" />
                <x-input :label="__('Planned quantity')" type="number" step="any" min="0" wire:model="planned_qty" required />
                <x-select :label="__('Route')" wire:model.live="route_id" :options="$routes" :placeholder="__('Choose…')" required />
                <x-select :label="__('Start stage')" wire:model="start_stage_id" :options="$stages" :placeholder="__('First stage')" :help="__('Start part-way, e.g. with bought part-made stock.')" />
                <x-select :label="__('End stage')" wire:model="end_stage_id" :options="$stages" :placeholder="__('Last stage')" />
                <x-select :label="__('Sales order line')" wire:model="sales_order_line_id" :options="$lines" :placeholder="__('For stock (no order)')" class="lg:col-span-2" />
                <x-select :label="__('Responsible')" wire:model="responsible_employee_id" :options="$employees" placeholder="—" />
                <x-date-input :label="__('Start date')" wire:model="start_date" required />
                <x-date-input :label="__('Target date')" wire:model="target_date" />
                <x-textarea :label="__('Notes')" wire:model="notes" class="sm:col-span-2 lg:col-span-3" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$ptc ? route('production.ptcs.show', $ptc) : route('production.ptcs.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
                    <x-custom-fields.inputs entity="ptc" class="mt-4" />
</x-card>
    </form>
</div>
