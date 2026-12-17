<?php

namespace App\Support;

/**
 * Checks for dates that arrive as text (form fields, address-bar filters).
 */
final class Dates
{
    /** A real calendar date written Y-m-d: "2026-13-01" or "2026-02-30" is not. */
    public static function isYmd(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
