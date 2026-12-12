<?php

namespace App\Support\Barcodes;

use Closure;

/**
 * Turns a scanned code into a record (P14). Modules register resolvers, keyed,
 * in order: e.g. variant by barcode/SKU, lot by lot number, location by code,
 * PTC by number. The first resolver that knows the code wins.
 */
class ScanLookup
{
    /** @var array<string, Closure(string): (array{type: string, id: int, label: string, variant_id?: int|null}|null)> */
    private static array $resolvers = [];

    /** @param  Closure(string): (array{type: string, id: int, label: string, variant_id?: int|null}|null)  $resolver */
    public static function register(string $key, Closure $resolver): void
    {
        self::$resolvers[$key] = $resolver;
    }

    /**
     * @param  list<string>|null  $types  only these kinds (variant, lot, location, ptc…)
     * @return array{type: string, id: int, label: string, variant_id?: int|null}|null
     */
    public function find(string $code, ?array $types = null): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        foreach (self::$resolvers as $resolver) {
            $hit = $resolver($code);
            if ($hit !== null && ($types === null || in_array($hit['type'], $types, true))) {
                return $hit;
            }
        }

        return null;
    }
}
