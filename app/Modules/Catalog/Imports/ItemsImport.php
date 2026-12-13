<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\Unit;
use App\Modules\Finance\Models\TaxRule;
use App\Support\Documents\DocumentException;
use App\Support\Imports\BaseImportType;

/**
 * Items (each gets its standard variant). The stock unit of an existing item never changes.
 */
class ItemsImport extends BaseImportType
{
    public function key(): string
    {
        return 'items';
    }

    public function label(): string
    {
        return 'Items';
    }

    public function permission(): string
    {
        return 'items.create';
    }

    public function module(): string
    {
        return 'catalog';
    }

    public function customFieldEntity(): ?string
    {
        return 'item';
    }

    public function columns(): array
    {
        return ['code' => 'Item code (matches existing items)', 'name' => 'Name', 'type' => 'raw_material, semi_finished or finished_good', 'unit' => 'Stock unit symbol, e.g. pcs',
            'can_buy' => 'yes / no', 'can_make' => 'yes / no', 'can_sell' => 'yes / no', 'selling_price' => 'Default selling price', 'purchase_cost' => 'Default purchase cost',
            'min_stock' => 'Reorder level', 'hs_code' => 'HS code', 'tax_category' => 'standard, reduced, zero or exempt', 'description' => 'Description'];
    }

    public function required(): array
    {
        return ['code', 'name', 'type', 'unit'];
    }

    public function example(): array
    {
        return ['code' => 'GLV-100', 'name' => 'Goalkeeper glove', 'type' => 'finished_good', 'unit' => 'pcs', 'can_buy' => 'no', 'can_make' => 'yes', 'can_sell' => 'yes',
            'selling_price' => '12.50', 'purchase_cost' => '', 'min_stock' => '100', 'hs_code' => '4203.21', 'tax_category' => 'standard', 'description' => ''];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen);
        $this->lengths($row, $errors, ['name' => 150, 'description' => 2000, 'hs_code' => 20]);
        $this->numbers($row, $errors, ['selling_price', 'purchase_cost', 'min_stock']);
        $this->flags($row, $errors, ['can_buy', 'can_make', 'can_sell']);
        if (($row['type'] ?? '') !== '' && ! array_key_exists((string) $row['type'], Item::TYPES)) {
            $errors['type'] = (string) __('One of: :list.', ['list' => implode(', ', array_keys(Item::TYPES))]);
        }
        if (($row['unit'] ?? '') !== '' && ! Unit::query()->where('symbol', $row['unit'])->where('is_active', true)->exists()) {
            $errors['unit'] = (string) __('No active unit with this symbol.');
        }
        if (($row['tax_category'] ?? '') !== '' && ! array_key_exists((string) $row['tax_category'], TaxRule::ITEM_CATEGORIES)) {
            $errors['tax_category'] = (string) __('One of: :list.', ['list' => implode(', ', array_keys(TaxRule::ITEM_CATEGORIES))]);
        }
        if (! isset($errors['can_buy']) && ! isset($errors['can_make']) && ! $this->yes($row['can_buy'] ?? null, true) && ! $this->yes($row['can_make'] ?? null)) {
            $errors['can_buy'] = (string) __('An item must be bought, made, or both.');
        }
        if (($row['hs_code'] ?? '') !== '' && ! preg_match('/^[0-9.]+$/', (string) $row['hs_code'])) {
            $errors['hs_code'] = (string) __('Digits and dots only.');
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Item::query()->where('code', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $item = Item::query()->firstOrNew(['code' => $this->code($row)]);
        $unit = Unit::query()->where('symbol', $row['unit'])->firstOrFail();
        if ($item->exists && $item->stock_unit_id !== $unit->id) {
            throw new DocumentException("{$item->code}: the stock unit of an existing item cannot change.");
        }
        $item->fill([
            'name' => trim((string) $row['name']), 'type' => $row['type'], 'stock_unit_id' => $unit->id,
            'can_buy' => $this->yes($row['can_buy'] ?? null, true), 'can_make' => $this->yes($row['can_make'] ?? null), 'can_sell' => $this->yes($row['can_sell'] ?? null),
            'default_selling_price' => $this->blankToNull($row['selling_price'] ?? null), 'default_purchase_cost' => $this->blankToNull($row['purchase_cost'] ?? null),
            'min_stock' => $this->blankToNull($row['min_stock'] ?? null), 'hs_code' => $this->blankToNull($row['hs_code'] ?? null),
            'tax_category' => $this->blankToNull($row['tax_category'] ?? null), 'description' => $this->blankToNull($row['description'] ?? null),
        ]);
        if (! $item->exists) {
            $item->is_active = true;
        }
        $item->save();
    }
}
