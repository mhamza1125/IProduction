<?php

namespace App\Support\Regional\Packs;

use App\Support\Regional\CountryPack;
use App\Support\Regional\PackField;

/** Pakistan: PKR, Asia/Karachi, dd-mm-yyyy, NTN/STRN/CNIC, FI and GD numbers on export invoices. */
final class PakistanPack implements CountryPack
{
    public function key(): string
    {
        return 'PK';
    }

    public function name(): string
    {
        return 'Pakistan';
    }

    public function defaults(): array
    {
        return ['currency' => 'PKR', 'timezone' => 'Asia/Karachi', 'date_format' => 'd-m-Y', 'thousands_separator' => ',', 'decimal_mark' => '.',
            'fiscal_year_start_month' => 7, 'week_start' => 1, 'country' => 'Pakistan'];
    }

    public function taxIdFields(string $for): array
    {
        $ntn = new PackField('ntn', 'NTN', 'National Tax Number', maxLength: 30);
        $cnic = fn (bool $unique, bool $printed = true) => new PackField('cnic', 'CNIC', 'Computerised National Identity Card, 13 digits.',
            rules: ['regex:/^\d{5}-?\d{7}-?\d$/'], ruleMessage: 'CNIC must be 13 digits, e.g. 35202-1234567-1.', unique: $unique, maxLength: 15, printed: $printed);

        return match ($for) {
            // The owner's CNIC is kept for the record but not printed on documents.
            'company' => [$ntn, new PackField('strn', 'STRN', 'Sales Tax Registration Number', maxLength: 30), $cnic(false, false)],
            'customer', 'vendor' => [$ntn],
            'employee' => [$cnic(true)],
            'contractor' => [new PackField('cnic_ntn', 'CNIC or NTN', maxLength: 30)],
        };
    }

    public function exportFields(): array
    {
        return [
            new PackField('fi_number', 'FI number', 'Financial Instrument number from the bank.'),
            new PackField('gd_number', 'GD number', 'Goods Declaration (customs).'),
            new PackField('gd_date', 'GD date', type: 'date'),
        ];
    }

    public function taxCodes(): array
    {
        // Data, not code: edit Packs/data/PK-taxes.json.
        return (array) json_decode((string) file_get_contents(__DIR__.'/data/PK-taxes.json'), true);
    }

    public function payrollStatutory(): array
    {
        // Data, not code: edit Packs/data/PK-payroll.json (verify every Finance Act).
        return (array) json_decode((string) file_get_contents(__DIR__.'/data/PK-payroll.json'), true);
    }

    public function chartTemplate(): string
    {
        return 'manufacturing';
    }
}
