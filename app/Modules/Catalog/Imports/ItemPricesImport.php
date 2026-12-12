<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\Item;
use App\Support\Imports\BaseImportType;

/**
 * Price list: default selling price and purchase cost of existing items (update only).
 */
class ItemPricesImport extends BaseImportType
{
    public function key(): string
    {
        return 'item_prices';
    }

    public function label(): string
    {
        return 'Price list (item prices)';
    }

    public function permission(): string
    {
        return 'items.edit';
    }

    public function module(): string
    {
        return 'catalog';
    }

    public function columns(): array
    {
        return ['code' => 'Existing item code', 'selling_price' => 'Default selling price (empty = unchanged)', 'purchase_cost' => 'Default purchase cost (empty = unchanged)'];
    }

    public function required(): array
    {
        return ['code'];
    }

    public function example(): array
    {
        return ['code' => 'GLV-100', 'selling_price' => '13.00', 'purchase_cost' => ''];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen);
        $this->numbers($row, $errors, ['selling_price', 'purchase_cost']);
        if (! isset($errors['code']) && ! $this->exists($row)) {
            $errors['code'] = (string) __('No item with this code (a price list only updates items).');
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Item::query()->where('code', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $item = Item::query()->where('code', $this->code($row))->firstOrFail();
        foreach (['selling_price' => 'default_selling_price', 'purchase_cost' => 'default_purchase_cost'] as $col => $attr) {
            if (trim((string) ($row[$col] ?? '')) !== '') {
                $item->{$attr} = trim((string) $row[$col]);
            }
        }
        $item->save();
    }
}
