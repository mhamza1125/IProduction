<?php

namespace App\Modules\People\Imports;

use App\Modules\Finance\Models\TaxRule;
use App\Modules\People\Models\Vendor;
use App\Support\Imports\BaseImportType;

class VendorsImport extends BaseImportType
{
    public function key(): string
    {
        return 'vendors';
    }

    public function label(): string
    {
        return 'Vendors';
    }

    public function permission(): string
    {
        return 'vendors.create';
    }

    public function module(): string
    {
        return 'people';
    }

    public function customFieldEntity(): ?string
    {
        return 'vendor';
    }

    public function columns(): array
    {
        return ['code' => 'Vendor code (matches existing vendors)', 'name' => 'Name', 'contact_person' => 'Contact person', 'email' => 'Email', 'phone' => 'Phone',
            'address' => 'Address', 'payment_terms' => 'Payment terms', 'tax_status' => 'registered, unregistered or exempt'];
    }

    public function required(): array
    {
        return ['code', 'name'];
    }

    public function example(): array
    {
        return ['code' => 'VEN-0100', 'name' => 'Leather Co', 'contact_person' => 'Mr. Akram', 'email' => '', 'phone' => '+92 52 1234567', 'address' => 'Sialkot', 'payment_terms' => '30 days', 'tax_status' => 'registered'];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen);
        $this->lengths($row, $errors, ['name' => 150, 'contact_person' => 150, 'email' => 150, 'phone' => 50, 'address' => 1000, 'payment_terms' => 150]);
        if (($row['email'] ?? '') !== '' && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = (string) __('Not an email address.');
        }
        if (($row['tax_status'] ?? '') !== '' && ! array_key_exists((string) $row['tax_status'], TaxRule::PARTY_STATUSES)) {
            $errors['tax_status'] = (string) __('One of: :list.', ['list' => implode(', ', array_keys(TaxRule::PARTY_STATUSES))]);
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Vendor::query()->where('code', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $v = Vendor::query()->firstOrNew(['code' => $this->code($row)]);
        $v->fill(['name' => trim((string) $row['name'])] + array_map(fn ($x) => $this->blankToNull($x), [
            'contact_person' => $row['contact_person'] ?? null, 'email' => $row['email'] ?? null, 'phone' => $row['phone'] ?? null,
            'address' => $row['address'] ?? null, 'payment_terms' => $row['payment_terms'] ?? null, 'tax_status' => $row['tax_status'] ?? null,
        ]));
        if (! $v->exists) {
            $v->is_active = true;
        }
        $v->save();
    }
}
