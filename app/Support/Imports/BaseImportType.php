<?php

namespace App\Support\Imports;

/**
 * Helpers shared by import types: required, length, number and yes/no checks.
 */
abstract class BaseImportType implements ImportType
{
    public function module(): string
    {
        return 'core';
    }

    /** Custom field entity of the records imported (Y1): its fields become extra columns cf_<key>. */
    public function customFieldEntity(): ?string
    {
        return null;
    }

    public function code(array $row): string
    {
        return trim((string) ($row['code'] ?? ''));
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, true>  $seen
     * @return array<string, string>
     */
    protected function common(array $row, array $seen, int $codeMax = 30): array
    {
        $errors = [];
        foreach ($this->required() as $col) {
            if (trim((string) ($row[$col] ?? '')) === '') {
                $errors[$col] = (string) __('Required.');
            }
        }
        $code = $this->code($row);
        if ($code !== '' && isset($seen[mb_strtolower($code)])) {
            $errors['code'] = (string) __('This code is in the file twice.');
        }
        if (mb_strlen($code) > $codeMax || ($code !== '' && ! preg_match('/^[A-Za-z0-9._\/-]+$/', $code))) {
            $errors['code'] = (string) __('Up to :n letters, numbers, dots, dashes, slashes or underscores.', ['n' => $codeMax]);
        }

        return $errors;
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, string>  $errors
     * @param  array<string, int>  $lengths  column => max length
     */
    protected function lengths(array $row, array &$errors, array $lengths): void
    {
        foreach ($lengths as $col => $max) {
            if (mb_strlen((string) ($row[$col] ?? '')) > $max) {
                $errors[$col] = (string) __('At most :n characters.', ['n' => $max]);
            }
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, string>  $errors
     * @param  list<string>  $columns
     */
    protected function numbers(array $row, array &$errors, array $columns, float $max = 99999999999999): void
    {
        foreach ($columns as $col) {
            $v = trim((string) ($row[$col] ?? ''));
            if ($v !== '' && (! is_numeric($v) || (float) $v < 0 || (float) $v > $max)) {
                $errors[$col] = (string) __('A number from 0 to :max.', ['max' => $max]);
            }
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, string>  $errors
     * @param  list<string>  $columns
     */
    protected function flags(array $row, array &$errors, array $columns): void
    {
        foreach ($columns as $col) {
            $v = mb_strtolower(trim((string) ($row[$col] ?? '')));
            if ($v !== '' && ! in_array($v, ['yes', 'no', 'y', 'n', '1', '0', 'true', 'false'], true)) {
                $errors[$col] = (string) __('Yes or no.');
            }
        }
    }

    protected function yes(?string $value, bool $default = false): bool
    {
        $v = mb_strtolower(trim((string) $value));

        return $v === '' ? $default : in_array($v, ['yes', 'y', '1', 'true'], true);
    }

    protected function blankToNull(?string $value): ?string
    {
        $v = trim((string) $value);

        return $v === '' ? null : $v;
    }
}
