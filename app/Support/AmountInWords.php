<?php

namespace App\Support;

/**
 * An amount written out for vouchers and cheques: "Rs One Lakh Twenty Thousand and 50/100 only" (the currency code first).
 * South Asian grouping (thousand, lakh, crore) or international (thousand, million, billion),
 * from the country pack's number format.
 */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function format(string $amount, string $currency, ?bool $southAsian = null): string
    {
        $southAsian ??= self::usesLakhs();
        $amount = Decimal::round(ltrim($amount, '-'));
        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '00');
        $words = self::words((int) $whole, $southAsian);
        $cents = (int) substr(str_pad($fraction, 2, '0'), 0, 2);

        return trim($currency.' '.($words === '' ? 'Zero' : $words).($cents > 0 ? " and {$cents}/100" : '').' only');
    }

    public static function words(int $n, bool $southAsian): string
    {
        if ($n === 0) {
            return '';
        }

        $scales = $southAsian
            ? [[10_000_000, 'Crore'], [100_000, 'Lakh'], [1_000, 'Thousand']]
            : [[1_000_000_000, 'Billion'], [1_000_000, 'Million'], [1_000, 'Thousand']];

        $parts = [];
        foreach ($scales as [$size, $name]) {
            if ($n >= $size) {
                // Crores can exceed 99: "One Hundred Twenty Crore".
                $parts[] = self::words(intdiv($n, $size), $southAsian).' '.$name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = self::belowThousand($n);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $n): string
    {
        $out = [];
        if ($n >= 100) {
            $out[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
        }
        if ($n >= 20) {
            $out[] = self::TENS[intdiv($n, 10)].($n % 10 ? ' '.self::ONES[$n % 10] : '');
        } elseif ($n > 0) {
            $out[] = self::ONES[$n];
        }

        return implode(' ', $out);
    }

    private static function usesLakhs(): bool
    {
        // Pakistan and India write 1,00,000; elsewhere 100,000.
        return in_array(strtoupper((string) app(Regional\Regional::class)->country()), ['PK', 'IN', 'BD', 'NP', 'LK'], true);
    }
}
