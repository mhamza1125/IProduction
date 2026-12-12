<?php

namespace App\Support\Imports;

/**
 * One kind of master-data import (P13). Rows are matched by code, never by
 * name: an existing code is updated, a new one created.
 */
interface ImportType
{
    public function key(): string;

    public function label(): string;

    /** Permission needed to import this type (besides imports.create). */
    public function permission(): string;

    /** Module the type belongs to (P2): hidden when that module is off. */
    public function module(): string;

    /**
     * Columns (heading => what to put in it). Required ones are listed in required().
     *
     * @return array<string, string>
     */
    public function columns(): array;

    /** @return list<string> */
    public function required(): array;

    /** @return array<string, string> one example row for the template */
    public function example(): array;

    /**
     * Problems in one row, by column (empty = fine). $seen holds the codes earlier in the file.
     *
     * @param  array<string, string|null>  $row
     * @param  array<string, true>  $seen
     * @return array<string, string>
     */
    public function validate(array $row, array $seen): array;

    /** @param  array<string, string|null>  $row  The row's matching code. */
    public function code(array $row): string;

    /** @param  array<string, string|null>  $row */
    public function exists(array $row): bool;

    /** @param  array<string, string|null>  $row  Creates or updates the record. */
    public function save(array $row): void;
}
