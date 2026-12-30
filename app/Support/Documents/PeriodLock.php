<?php

namespace App\Support\Documents;

use App\Modules\Core\Services\Settings;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Settings > Period lock. Nothing dated on or before the lock date can be
 * posted or changed, except by a user with "period_lock.override" who gives a reason.
 *
 * JournalPoster checks every journal's date here, so no posting route can skip
 * the lock. A document posted with an override runs its effects inside
 * overriding(), and the journals it writes reuse that reason (logged once).
 */
class PeriodLock
{
    private ?string $override = null;

    /** @var array<string, true> overrides already logged in the current overriding() scope */
    private array $logged = [];

    public function __construct(private readonly Settings $settings) {}

    /**
     * Runs $fn with an override reason that every lock check inside it uses
     * when it is not given one of its own (the user must still hold the permission).
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public function overriding(?string $reason, Closure $fn): mixed
    {
        [$previous, $previousLogged] = [$this->override, $this->logged];
        $this->override = blank($reason) ? $previous : $reason;

        try {
            return $fn();
        } finally {
            [$this->override, $this->logged] = [$previous, $previousLogged];
        }
    }

    public function lockDate(): ?CarbonImmutable
    {
        $date = $this->settings->get('period_lock.date');

        return $date ? CarbonImmutable::parse((string) $date)->endOfDay() : null;
    }

    public function isLocked(CarbonInterface $date): bool
    {
        $lock = $this->lockDate();

        return $lock !== null && $date->lessThanOrEqualTo($lock);
    }

    /**
     * @throws DocumentException when the date is locked and no valid override is given
     */
    public function assertOpen(CarbonInterface $date, ?string $overrideReason = null, ?object $subject = null): void
    {
        if (! $this->isLocked($date)) {
            return;
        }

        $overrideReason = blank($overrideReason) ? $this->override : $overrideReason;
        $user = auth()->user();
        $lockDate = Format::date($this->lockDate());

        if ($user === null || ! $user->can('period_lock.override')) {
            throw new DocumentException("The period up to {$lockDate} is locked.");
        }

        if (blank($overrideReason)) {
            throw new DocumentException("The period up to {$lockDate} is locked. Give a reason to override the lock.");
        }

        $key = $overrideReason.'|'.$date->format('Y-m-d');
        if ($this->override !== null && isset($this->logged[$key])) {
            return;
        }
        $this->logged[$key] = true;

        activity('period_lock')
            ->performedOn($subject instanceof Model ? $subject : null)
            ->withProperties(['reason' => $overrideReason, 'date' => $date->format('Y-m-d'), 'lock_date' => $lockDate])
            ->event('override')
            ->log('Period lock overridden');
    }
}
