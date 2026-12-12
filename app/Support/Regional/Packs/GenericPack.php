<?php

namespace App\Support\Regional\Packs;

use App\Support\Regional\CountryPack;
use App\Support\Regional\PackField;

/** Neutral pack for any country without its own: one tax ID per record, ISO dates, no export extras. */
final class GenericPack implements CountryPack
{
    public function key(): string
    {
        return 'GENERIC';
    }

    public function name(): string
    {
        return 'Generic (any country)';
    }

    public function defaults(): array
    {
        return ['currency' => 'USD', 'timezone' => 'UTC', 'date_format' => 'Y-m-d', 'thousands_separator' => ',', 'decimal_mark' => '.',
            'fiscal_year_start_month' => 1, 'week_start' => 1, 'country' => ''];
    }

    public function taxIdFields(string $for): array
    {
        return match ($for) {
            'company' => [new PackField('tax_id', 'Tax ID', 'VAT, GST or tax registration number.'), new PackField('registration_number', 'Company registration number')],
            'customer', 'vendor', 'contractor' => [new PackField('tax_id', 'Tax ID')],
            'employee' => [new PackField('national_id', 'National ID', unique: true, maxLength: 30)],
        };
    }

    public function exportFields(): array
    {
        return [];
    }

    public function taxCodes(): array
    {
        return [];
    }

    public function payrollStatutory(): array
    {
        // No country rules: the company enters its own tax table and schemes.
        return ['tax_year_start_month' => 1, 'income_tax' => null, 'schemes' => []];
    }

    public function chartTemplate(): string
    {
        return 'manufacturing';
    }
}
