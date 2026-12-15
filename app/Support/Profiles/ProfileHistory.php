<?php

namespace App\Support\Profiles;

use App\Models\User;
use App\Support\Decimal;
use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Reads a profile's records across modules through the registered sections:
 * a summary per section for a period, one section's records page by page,
 * and a combined timeline. Read-only; every section checks its permission,
 * and amounts are hidden without the section's amount permission.
 *
 * @phpstan-type Row array{section: string, key: string, date: string, title: string, detail: string|null, status: string|null, amount: string|null, url: string|null}
 */
class ProfileHistory
{
    /**
     * @return list<array{key: string, label: string, count: int, totals: list<string>, latest: list<Row>}>
     */
    public function overview(Model $profile, User $user, ?CarbonInterface $from, ?CarbonInterface $to, int $latest = 5): array
    {
        $out = [];
        foreach (ProfileSections::for($profile, $user) as $section) {
            $base = $this->base($section, $profile, $from, $to);
            $count = (clone $base)->count();
            if ($count === 0) {
                continue;
            }
            $out[] = ['key' => $section->key, 'label' => $section->label, 'count' => $count,
                'totals' => $this->totals($section, $base, $user), 'latest' => $this->rows($section, $profile, $user, $from, $to, $latest)];
        }

        return $out;
    }

    /**
     * One section's records, newest first.
     *
     * @return list<Row>
     */
    public function rows(ProfileSection $section, Model $profile, User $user, ?CarbonInterface $from, ?CarbonInterface $to, int $limit, int $offset = 0): array
    {
        if (! $section->appliesTo($profile) || ! $user->can($section->permission)) {
            return [];
        }
        $showAmounts = $section->amountPermission === null || $user->can($section->amountPermission);
        $date = $section->dateColumn;

        return $this->base($section, $profile, $from, $to)->orderByDesc($date)->orderByDesc($this->table($section, $profile).'.id')
            ->offset($offset)->limit($limit)->get()
            ->map(function (Model $record) use ($section, $showAmounts, $date) {
                $r = ($section->row)($record);
                $d = $record->getAttribute($date);

                return ['section' => $section->label, 'key' => $section->key.':'.$record->getKey(),
                    'date' => $d instanceof CarbonInterface ? $d->toDateString() : (string) $d,
                    'title' => $r['title'], 'detail' => $r['detail'] ?? null, 'status' => $r['status'] ?? null,
                    'amount' => $showAmounts ? ($r['amount'] ?? null) : null, 'url' => $r['url'] ?? null];
            })->values()->all();
    }

    /**
     * Every visible section merged, newest first. Each section contributes at
     * most offset + limit rows, so paging stays cheap on long histories.
     *
     * @return list<Row>
     */
    public function timeline(Model $profile, User $user, ?CarbonInterface $from, ?CarbonInterface $to, int $limit, int $offset = 0): array
    {
        $all = [];
        foreach (ProfileSections::for($profile, $user) as $section) {
            array_push($all, ...$this->rows($section, $profile, $user, $from, $to, $offset + $limit));
        }
        usort($all, fn ($a, $b) => [$b['date'], $b['key']] <=> [$a['date'], $a['key']]);

        return array_slice($all, $offset, $limit);
    }

    /** @return Builder<covariant Model> */
    private function base(ProfileSection $section, Model $profile, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        $query = ($section->query)($profile);
        $column = $this->table($section, $profile).'.'.$section->dateColumn;
        if ($from) {
            $query->where($column, '>=', $from->toDateString());
        }
        if ($to) {
            $query->where($column, '<=', $to->toDateString().' 23:59:59');
        }

        return $query;
    }

    private function table(ProfileSection $section, Model $profile): string
    {
        return ($section->query)($profile)->getModel()->getTable();
    }

    /**
     * Period total per currency, leaving out excluded statuses.
     *
     * @param  Builder<covariant Model>  $base
     * @return list<string>
     */
    private function totals(ProfileSection $section, Builder $base, User $user): array
    {
        if ($section->amountColumn === null || ($section->amountPermission !== null && ! $user->can($section->amountPermission))) {
            return [];
        }
        $table = $base->getModel()->getTable();
        $q = (clone $base)->toBase();
        if ($section->excludeStatuses !== [] && $this->hasStatus($table)) {
            $q->whereNotIn($table.'.status', $section->excludeStatuses);
        }
        $currency = $section->currencyColumn ? $table.'.'.$section->currencyColumn : null;
        $q->selectRaw('SUM('.$table.'.'.$section->amountColumn.') as t');
        if ($currency) {
            $q->addSelect([$currency.' as c'])->groupBy($currency);
        }

        return $q->get()->filter(fn ($r) => ! Decimal::isZero((string) $r->t))
            ->map(fn ($r) => Format::money((string) $r->t, $currency ? (string) $r->c : base_currency()))->values()->all();
    }

    /** @var array<string, bool> */
    private array $statusColumns = [];

    private function hasStatus(string $table): bool
    {
        return $this->statusColumns[$table] ??= Schema::hasColumn($table, 'status');
    }
}
