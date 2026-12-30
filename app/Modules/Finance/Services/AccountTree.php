<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\GlAccount;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * The chart of accounts as a tree: accounts in order under their groups, each with its
 * level, and amounts added up into every group above them (screen, exports and reports).
 */
class AccountTree
{
    /**
     * Accounts depth-first, ordered by code within each group.
     *
     * @param  Collection<int, GlAccount>  $accounts
     * @return list<array{account: GlAccount, depth: int}>
     */
    public function ordered(Collection $accounts): array
    {
        $ids = $accounts->pluck('id')->flip();
        $children = [];
        foreach ($accounts->sortBy('code', SORT_NATURAL) as $a) {
            // An account whose parent is not in the list (filtered out) starts its own branch.
            $parent = $a->parent_id !== null && $ids->has($a->parent_id) ? $a->parent_id : 0;
            $children[$parent][] = $a;
        }

        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$out, $children): void {
            foreach ($children[$parent] ?? [] as $a) {
                $out[] = ['account' => $a, 'depth' => $depth];
                $walk($a->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /**
     * Adds each account's amounts into every group above it.
     *
     * @param  Collection<int, GlAccount>  $accounts  all accounts (groups included)
     * @param  array<int, array<string, string>>  $amounts  account id => [column => amount]
     * @return array<int, array<string, string>> account id => [column => total of it and everything under it]
     */
    public function rollUp(Collection $accounts, array $amounts): array
    {
        $parents = $accounts->pluck('parent_id', 'id')->all();
        $totals = [];
        foreach ($amounts as $id => $columns) {
            for ($node = $id, $guard = 0; $node !== null && $guard < 50; $node = $parents[$node] ?? null, $guard++) {
                foreach ($columns as $column => $amount) {
                    $totals[$node][$column] = Decimal::add($totals[$node][$column] ?? '0', $amount);
                }
            }
        }

        return $totals;
    }
}
