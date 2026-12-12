<?php

namespace App\Modules\Catalog\Imports;

use App\Modules\Catalog\Models\Bom;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Core\Models\Unit;
use App\Support\Imports\BaseImportType;

/**
 * BOM lines: one row per component; the rows of an item go into a new draft BOM
 * version of it (approved on the BOM screen as usual). Matching is by item and
 * component code: a component already on the draft is updated.
 */
class BomLinesImport extends BaseImportType
{
    /** @var array<int, Bom> item id => draft made during this import */
    private array $drafts = [];

    public function key(): string
    {
        return 'bom_lines';
    }

    public function label(): string
    {
        return 'BOMs (components)';
    }

    public function permission(): string
    {
        return 'boms.create';
    }

    public function module(): string
    {
        return 'production';
    }

    public function code(array $row): string
    {
        return trim((string) ($row['item_code'] ?? '')).' / '.trim((string) ($row['component_code'] ?? ''));
    }

    public function columns(): array
    {
        return ['item_code' => 'Item made (code)', 'component_code' => 'Component item code', 'quantity' => 'Quantity per one item made', 'unit' => 'Unit symbol (default: the component\'s stock unit)', 'wastage_percent' => 'Wastage % (default 0)'];
    }

    public function required(): array
    {
        return ['item_code', 'component_code', 'quantity'];
    }

    public function example(): array
    {
        return ['item_code' => 'GLV-100', 'component_code' => 'LEA-01', 'quantity' => '0.2', 'unit' => 'kg', 'wastage_percent' => '5'];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = [];
        foreach ($this->required() as $col) {
            if (trim((string) ($row[$col] ?? '')) === '') {
                $errors[$col] = (string) __('Required.');
            }
        }
        if (isset($seen[mb_strtolower($this->code($row))])) {
            $errors['component_code'] = (string) __('This component is in the file twice for the item.');
        }
        $item = Item::query()->where('code', $row['item_code'] ?? '')->first();
        if (! isset($errors['item_code']) && ($item === null || ! $item->can_make)) {
            $errors['item_code'] = (string) __('No item with this code that is made.');
        }
        $component = Item::query()->where('code', $row['component_code'] ?? '')->first();
        if (! isset($errors['component_code']) && $component === null) {
            $errors['component_code'] = (string) __('No item with this code.');
        }
        if ($item && $component && $item->id === $component->id) {
            $errors['component_code'] = (string) __('An item cannot be its own component.');
        }
        $this->numbers($row, $errors, ['quantity', 'wastage_percent']);
        if (($row['quantity'] ?? '') !== '' && is_numeric($row['quantity']) && (float) $row['quantity'] <= 0) {
            $errors['quantity'] = (string) __('Above zero.');
        }
        if (($row['wastage_percent'] ?? '') !== '' && is_numeric($row['wastage_percent']) && (float) $row['wastage_percent'] > 100) {
            $errors['wastage_percent'] = (string) __('At most 100.');
        }
        if (($row['unit'] ?? '') !== '' && ! Unit::query()->where('symbol', $row['unit'])->exists()) {
            $errors['unit'] = (string) __('No unit with this symbol.');
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        $item = Item::query()->where('code', $row['item_code'] ?? '')->first();

        return $item !== null && $item->boms()->where('status', Bom::DRAFT)->whereHas('lines', fn ($q) => $q->whereHas('componentItem', fn ($c) => $c->where('code', $row['component_code'] ?? '')))->exists();
    }

    public function save(array $row): void
    {
        $item = Item::query()->where('code', $row['item_code'])->firstOrFail();
        $component = Item::query()->where('code', $row['component_code'])->firstOrFail();
        $bom = $this->drafts[$item->id] ??= ($item->boms()->where('status', Bom::DRAFT)->first() ?? app(BomService::class)->newVersion($item));
        $unitId = ($row['unit'] ?? '') !== '' ? Unit::query()->where('symbol', $row['unit'])->value('id') : $component->stock_unit_id;
        $bom->lines()->updateOrCreate(['component_item_id' => $component->id], ['quantity' => (string) $row['quantity'], 'unit_id' => $unitId,
            'wastage_percent' => ($row['wastage_percent'] ?? '') === '' ? 0 : (string) $row['wastage_percent']]);
    }
}
