<?php

namespace App\Support\Regional;

/**
 * Everything that differs between countries, in one class per country
 * (app/Support/Regional/Packs). Adding a country means adding a class there:
 * packs are discovered automatically.
 */
interface CountryPack
{
    /** Stable key saved in settings, e.g. "PK". */
    public function key(): string;

    public function name(): string;

    /**
     * Regional defaults used until the company saves its own.
     *
     * @return array{currency: string, timezone: string, date_format: string, thousands_separator: string, decimal_mark: string, fiscal_year_start_month: int, week_start: int, country: string}
     */
    public function defaults(): array;

    /**
     * Tax and registration identifiers for a kind of record.
     *
     * @param  'company'|'customer'|'vendor'|'employee'|'contractor'  $for
     * @return list<PackField>
     */
    public function taxIdFields(string $for): array;

    /**
     * Extra export document fields on commercial invoices (customs, bank references).
     *
     * @return list<PackField>
     */
    public function exportFields(): array;

    /**
     * Default tax data for the tax engine (P7), loaded by TaxSetup: ['codes' => [...],
     * 'groups' => [...], 'rules' => [...]] (see Packs/data/PK-taxes.json); [] = none.
     *
     * @return array<string, mixed>
     */
    public function taxCodes(): array;

    /** Chart of accounts template key offered first in setup (P5). */
    /**
     * Payroll deductions required by law (P24): tax year start month, salary
     * income tax slabs and contribution schemes (pension, social security).
     * Starting values only; companies edit them in Payroll › Statutory.
     *
     * @return array{tax_year_start_month?: int, income_tax?: array<string, mixed>|null, schemes?: list<array<string, mixed>>}
     */
    public function payrollStatutory(): array;

    public function chartTemplate(): string;
}
