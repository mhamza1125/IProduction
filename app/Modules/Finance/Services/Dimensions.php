<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Dimension;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Support\Documents\DocumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Analytic dimensions (P11). A journal line's values come from, in order: the
 * line itself, the journal entry's defaults, the party on the line, then the
 * source document's dimensionDefaults(). Accounts flagged
 * requires_dimension1/2 refuse lines without a value of an active dimension.
 */
class Dimensions
{
    /** @var array<int, Dimension|null>|null */
    private ?array $active = null;

    /** @return array<int, Dimension|null> slot => active dimension */
    public function active(): array
    {
        if ($this->active === null) {
            $rows = Dimension::query()->where('is_active', true)->get()->keyBy('slot');
            $this->active = [1 => $rows->get(1), 2 => $rows->get(2)];
        }

        return $this->active;
    }

    public function flush(): void
    {
        $this->active = null;
    }

    public function any(): bool
    {
        return array_filter($this->active()) !== [];
    }

    /** @return Collection<int, string> id => label of the active values of a slot */
    public function options(int $slot): Collection
    {
        $dim = $this->active()[$slot] ?? null;

        return $dim ? DimensionValue::query()->where('dimension_id', $dim->id)->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]) : collect();
    }

    /**
     * Resolves a line's two values and checks them.
     *
     * @param  array{0: int|null, 1: int|null}|null  $line
     * @param  array{0: int|null, 1: int|null}  $entry
     * @return array{0: int|null, 1: int|null}
     */
    public function resolve(GlAccount $account, ?array $line, array $entry, ?Model $ledgerable, ?Model $source): array
    {
        $out = [null, null];
        foreach ([1, 2] as $slot) {
            $i = $slot - 1;
            $dim = $this->active()[$slot];
            if ($dim === null) {
                continue; // dimension switched off: nothing recorded
            }
            $value = $line[$i] ?? $entry[$i] ?? $this->defaultOf($ledgerable, $slot) ?? $this->sourceDefault($source, $slot);
            if ($value !== null && ! DimensionValue::query()->whereKey($value)->where('dimension_id', $dim->id)->exists()) {
                throw new DocumentException("That {$dim->name} value does not exist.");
            }
            if ($value === null && $account->getAttribute('requires_dimension'.$slot)) {
                throw new DocumentException("Account {$account->code} {$account->name} needs a {$dim->name}.");
            }
            $out[$i] = $value;
        }

        return $out;
    }

    private function defaultOf(?Model $model, int $slot): ?int
    {
        // Parties without dimension defaults (contractors) have no such column: no default.
        $v = $model !== null && array_key_exists('dimension'.$slot.'_id', $model->getAttributes()) ? $model->getAttribute('dimension'.$slot.'_id') : null;

        return $v === null ? null : (int) $v;
    }

    private function sourceDefault(?Model $source, int $slot): ?int
    {
        if ($source !== null && method_exists($source, 'dimensionDefaults')) {
            $d = $source->dimensionDefaults();

            return $d[$slot - 1] ?? null;
        }

        return null;
    }
}
