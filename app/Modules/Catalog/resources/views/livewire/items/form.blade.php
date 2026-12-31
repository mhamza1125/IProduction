<div>
    <x-page-header :title="$item ? 'Edit item' : 'New item'" :description="$item?->code" />

    <form wire:submit="save" data-save-shortcut class="max-w-4xl space-y-6">
<x-form-errors />
        <x-card :title="__('Item')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Code')" wire:model="code" :help="$item ? null : 'Leave empty to number automatically (ITM-0001).'" />
                <x-select :label="__('Type')" wire:model.live="type" :options="$types" required />
                <x-input :label="__('Name')" wire:model="name" required autofocus class="sm:col-span-2" />
                <x-select :label="__('Category')" wire:model="category_id" :options="$categories" placeholder="—" />
                <x-input :label="__('Minimum stock')" type="number" step="any" min="0" wire:model="min_stock" />
                <x-select :label="__('Quality inspection on receipt')" wire:model="inspection_required" :options="['' => __('As its category'), '1' => __('Always inspect'), '0' => __('Never inspect')]" />
                <x-textarea :label="__('Description')" wire:model="description" rows="2" class="sm:col-span-2" />
                <div class="flex flex-wrap gap-x-6 gap-y-2 sm:col-span-2">
                    <x-checkbox wire:model="can_buy" :label="__('Can be bought')" />
                    <x-checkbox wire:model="can_make" :label="__('Can be made')" />
                    <x-checkbox wire:model="can_sell" :label="__('Can be sold')" />
                </div>
                @error('can_buy') <p class="text-xs text-danger sm:col-span-2">{{ $message }}</p> @enderror
                <p class="text-xs text-subtle sm:col-span-2">{{ __('An item can be both bought and made; whether to make or buy is decided when planning each order line.') }}</p>
            </div>
                    <x-custom-fields.inputs entity="item" class="mt-4" />
</x-card>

        <x-card :title="__('Units')">
            <div class="grid gap-4 sm:grid-cols-3">
                @php($unitLocked = $this->unitLocked())
                <x-select :label="__('Stock unit')" wire:model="stock_unit_id" :options="$units" required :disabled="$unitLocked"
                          :help="$unitLocked ? __('Fixed: this item is already used (stock, documents, material lists or production), whose quantities are in this unit.') : ($item ? __('Can be changed until the item is used anywhere.') : null)" />
                <x-select :label="__('Purchase unit')" wire:model="purchase_unit_id" :options="$units" :placeholder="__('Same as stock')" />
                <x-select :label="__('Sales unit')" wire:model="sales_unit_id" :options="$units" :placeholder="__('Same as stock')" />
            </div>
            <p class="mt-2 text-xs text-subtle">{{ __('Conversions between units are set in Settings › Units, or on this item after saving.') }}</p>
        </x-card>

        <x-card :title="__('Prices and tax')">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-input :label="__('Default selling price')" type="number" step="any" min="0" wire:model="default_selling_price" />
                @if ($canSeeCost)
                    <x-input :label="'Default purchase cost ('.base_currency().')'" type="number" step="any" min="0" wire:model="default_purchase_cost" />
                @endif
                <x-input :label="__('Over-receipt tolerance (%)')" type="number" step="0.01" min="0" max="100" wire:model="over_receipt_percent" :help="__('Empty = vendor or company default.')" />
                <x-input :label="__('Tax rate (%)')" type="number" step="0.01" min="0" max="100" wire:model="tax_rate" />
                <x-select :label="__('Tax category')" wire:model="tax_category" :options="\App\Modules\Finance\Models\TaxRule::ITEM_CATEGORIES" :placeholder="__('Standard')" />
                @include('finance::partials.dimension-defaults')
                <x-input :label="__('Tax notes')" wire:model="tax_notes" class="sm:col-span-2" />
                <x-input :label="__('HS code')" wire:model="hs_code" :placeholder="__('e.g. 4203.29.10')" :help="__('Harmonized System code, printed on commercial invoices.')" />
                <x-input :label="__('Country of origin')" wire:model="origin_country" :placeholder="regional()->country()" :help="__('Leave empty to use the company\'s country.')" />
            </div>
        </x-card>

        <x-card :title="__('Image')">
            <div class="flex items-center gap-4">
                @if ($image)
                    <img src="{{ $image->temporaryUrl() }}" alt="" class="h-16 w-16 rounded object-cover">
                @elseif ($item?->image_path)
                    <img src="{{ Storage::disk('public')->url($item->image_path) }}" alt="" class="h-16 w-16 rounded object-cover">
                @endif
                <input type="file" wire:model="image" accept="image/*" class="text-sm text-muted file:me-3 file:rounded-md file:border-0 file:bg-hover file:px-3 file:py-1.5 file:text-sm">
                @error('image') <p class="text-xs text-danger">{{ $message }}</p> @enderror
            </div>
        </x-card>

        <x-card>
            <x-checkbox wire:model="is_active" :label="__('Active')" :help="__('Inactive items cannot be used on new documents.')" />
            <x-slot:footer>
                <x-button variant="secondary" :href="$item ? route('catalog.items.show', $item) : route(\App\Modules\Catalog\Models\Item::groupRoute((string) $type))">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
