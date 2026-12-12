<?php

namespace App\Modules\Core\Imports;

use App\Modules\Core\Models\Unit;
use App\Support\Imports\BaseImportType;

class UnitsImport extends BaseImportType
{
    public function key(): string
    {
        return 'units';
    }

    public function label(): string
    {
        return 'Units of measure';
    }

    public function permission(): string
    {
        return 'units.create';
    }

    public function columns(): array
    {
        return ['code' => 'Symbol, e.g. pcs, kg, dz (matches existing units)', 'name' => 'Name', 'allows_decimal' => 'yes / no (default yes)'];
    }

    public function required(): array
    {
        return ['code', 'name'];
    }

    public function example(): array
    {
        return ['code' => 'dz', 'name' => 'Dozen', 'allows_decimal' => 'no'];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen, 15);
        $this->lengths($row, $errors, ['name' => 50]);
        $this->flags($row, $errors, ['allows_decimal']);

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Unit::query()->where('symbol', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $unit = Unit::query()->firstOrNew(['symbol' => $this->code($row)]);
        $unit->fill(['name' => trim((string) $row['name']), 'allows_decimal' => $this->yes($row['allows_decimal'] ?? null, true)]);
        if (! $unit->exists) {
            $unit->is_active = true;
        }
        $unit->save();
    }
}
