<?php

namespace App\Support\Housekeeping;

use App\Modules\Core\Services\Settings;
use Throwable;

/** Retention periods (P17), from Settings › Housekeeping. */
class RetentionPolicy
{
    public const DEFAULTS = [
        // Audit log: years to keep (0 = forever). Entries about posted documents are always kept.
        'retention.activity_years' => 3,
        // Notifications already read: days to keep.
        'retention.notifications_days' => 180,
        // Failed queue jobs: days to keep.
        'retention.failed_jobs_days' => 30,
        // Temporary upload and export files: hours to keep.
        'retention.temp_files_hours' => 24,
    ];

    /** Lowest values allowed, so a typo cannot wipe recent history. */
    public const MINIMUMS = [
        'retention.activity_years' => 0,
        'retention.notifications_days' => 7,
        'retention.failed_jobs_days' => 1,
        'retention.temp_files_hours' => 1,
    ];

    public function __construct(private readonly Settings $settings) {}

    public function get(string $key): int
    {
        try {
            $value = (int) $this->settings->get($key, self::DEFAULTS[$key]);
        } catch (Throwable) {
            $value = self::DEFAULTS[$key];
        }

        return max(self::MINIMUMS[$key], $value);
    }

    public function activityYears(): int
    {
        return $this->get('retention.activity_years');
    }
}
