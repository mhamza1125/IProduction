<?php

namespace App\Support\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * IBAN format check (X2, ISO 13616): country code, check digits, the length
 * for countries listed here, and the mod-97 checksum. Spaces are ignored.
 */
class Iban implements ValidationRule
{
    /** Known lengths by country (others: 15–34 characters). */
    public const LENGTHS = [
        'PK' => 24, 'AE' => 23, 'SA' => 24, 'QA' => 29, 'BH' => 22, 'KW' => 30, 'OM' => 23, 'TR' => 26, 'GB' => 22, 'DE' => 22, 'FR' => 27,
        'NL' => 18, 'BE' => 16, 'IT' => 27, 'ES' => 24, 'PT' => 25, 'IE' => 22, 'CH' => 21, 'AT' => 20, 'SE' => 24, 'NO' => 15, 'DK' => 18, 'PL' => 28, 'EG' => 29, 'JO' => 30,
    ];

    public static function normalise(string $iban): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $iban));
    }

    public static function valid(string $iban): bool
    {
        $iban = self::normalise($iban);
        if (! preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }
        $country = substr($iban, 0, 2);
        if (isset(self::LENGTHS[$country]) && strlen($iban) !== self::LENGTHS[$country]) {
            return false;
        }
        // Move the first four characters to the end, letters to numbers (A=10…), then mod 97 must be 1.
        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $ch) {
            $digits .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }
        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ((string) $remainder.$chunk) % 97;
        }

        return $remainder === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value) || ! self::valid($value)) {
            $country = is_string($value) ? substr(self::normalise($value), 0, 2) : '';
            $fail(isset(self::LENGTHS[$country])
                ? __('This is not a valid IBAN (:country IBANs have :n characters and a check digit).', ['country' => $country, 'n' => self::LENGTHS[$country]])
                : __('This is not a valid IBAN.'));
        }
    }
}
