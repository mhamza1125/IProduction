<?php

namespace App\Modules\People\Imports;

use App\Modules\Core\Models\Currency;
use App\Modules\Finance\Models\TaxRule;
use App\Modules\People\Models\Customer;
use App\Support\Documents\DocumentException;
use App\Support\Imports\BaseImportType;

class CustomersImport extends BaseImportType
{
    public function key(): string
    {
        return 'customers';
    }

    public function label(): string
    {
        return 'Customers';
    }

    public function permission(): string
    {
        return 'customers.create';
    }

    public function module(): string
    {
        return 'people';
    }

    public function customFieldEntity(): ?string
    {
        return 'customer';
    }

    public function columns(): array
    {
        return ['code' => 'Customer code (matches existing customers)', 'name' => 'Name', 'currency' => 'Currency code, e.g. USD', 'company' => 'Company', 'email' => 'Email', 'phone' => 'Phone',
            'country' => 'Country', 'billing_address' => 'Billing address', 'payment_terms' => 'Payment terms', 'payment_days' => 'Days to pay', 'credit_limit' => 'Credit limit', 'tax_status' => 'registered, unregistered or exempt'];
    }

    public function required(): array
    {
        return ['code', 'name', 'currency'];
    }

    public function example(): array
    {
        return ['code' => 'CUS-0100', 'name' => 'Hamburg Sports GmbH', 'currency' => 'EUR', 'company' => '', 'email' => 'buying@example.com', 'phone' => '', 'country' => 'Germany',
            'billing_address' => '', 'payment_terms' => '30% advance', 'payment_days' => '60', 'credit_limit' => '50000', 'tax_status' => ''];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = $this->common($row, $seen);
        $this->lengths($row, $errors, ['name' => 150, 'company' => 150, 'email' => 150, 'phone' => 50, 'country' => 100, 'billing_address' => 1000, 'payment_terms' => 150]);
        $this->numbers($row, $errors, ['credit_limit']);
        $this->numbers($row, $errors, ['payment_days'], 365);
        if (($row['email'] ?? '') !== '' && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = (string) __('Not an email address.');
        }
        if (($row['currency'] ?? '') !== '' && ! Currency::query()->where('code', strtoupper((string) $row['currency']))->where('is_active', true)->exists()) {
            $errors['currency'] = (string) __('No active currency with this code.');
        }
        if (($row['tax_status'] ?? '') !== '' && ! array_key_exists((string) $row['tax_status'], TaxRule::PARTY_STATUSES)) {
            $errors['tax_status'] = (string) __('One of: :list.', ['list' => implode(', ', array_keys(TaxRule::PARTY_STATUSES))]);
        }
        $existing = Customer::query()->where('code', $this->code($row))->first();
        if ($existing && ($row['currency'] ?? '') !== '' && $existing->currency_code !== strtoupper((string) $row['currency'])) {
            $errors['currency'] = (string) __('An existing customer\'s currency cannot change.');
        }

        return $errors;
    }

    public function exists(array $row): bool
    {
        return Customer::query()->where('code', $this->code($row))->exists();
    }

    public function save(array $row): void
    {
        $c = Customer::query()->firstOrNew(['code' => $this->code($row)]);
        if ($c->exists && $c->currency_code !== strtoupper((string) $row['currency'])) {
            throw new DocumentException('An existing customer\'s currency cannot change.');
        }
        $c->fill(['name' => trim((string) $row['name']), 'currency_code' => strtoupper((string) $row['currency'])] + array_map(fn ($v) => $this->blankToNull($v), [
            'company' => $row['company'] ?? null, 'email' => $row['email'] ?? null, 'phone' => $row['phone'] ?? null, 'country' => $row['country'] ?? null,
            'billing_address' => $row['billing_address'] ?? null, 'payment_terms' => $row['payment_terms'] ?? null, 'payment_days' => $row['payment_days'] ?? null,
            'credit_limit' => $row['credit_limit'] ?? null, 'tax_status' => $row['tax_status'] ?? null,
        ]));
        if (! $c->exists) {
            $c->is_active = true;
        }
        $c->save();
    }
}
