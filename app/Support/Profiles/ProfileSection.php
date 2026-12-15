<?php

namespace App\Support\Profiles;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One kind of record shown on a person's or business's profile (customer,
 * vendor, employee, contractor): which profiles it applies to, the
 * permission to see it, how to find the records and how to show one.
 * Modules register their own sections (ProfileSections::register), so the
 * profile never reads another module's tables itself.
 */
final readonly class ProfileSection
{
    /**
     * @param  list<class-string<Model>>  $profiles  profile classes it applies to
     * @param  Closure(Model): Builder<covariant Model>  $query  the profile's records
     * @param  Closure(Model): array{title: string, detail?: string|null, status?: string|null, amount?: string|null, url?: string|null}  $row
     * @param  string|null  $amountColumn  summed (per currency) for the period total; NULL = count only
     * @param  string|null  $currencyColumn  NULL = base currency
     * @param  string|null  $amountPermission  needed to see amounts (e.g. salary.view)
     * @param  list<string>  $excludeStatuses  statuses left out of totals (cancelled…)
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $profiles,
        public string $permission,
        public Closure $query,
        public string $dateColumn,
        public Closure $row,
        public ?string $amountColumn = null,
        public ?string $currencyColumn = null,
        public ?string $amountPermission = null,
        public array $excludeStatuses = ['cancelled'],
        public int $order = 100,
    ) {}

    public function appliesTo(Model $profile): bool
    {
        foreach ($this->profiles as $class) {
            if ($profile instanceof $class) {
                return true;
            }
        }

        return false;
    }
}
