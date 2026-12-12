<?php

namespace App\Support\Monitoring;

use App\Modules\Core\Services\Alerts;
use Illuminate\Support\Facades\Cache;

/**
 * Raises administrator alerts (in the app, and by email when P15 is on) for
 * problems on a self-hosted server (P18): backup older than 26 hours, failed
 * restore check, queue worker down, low disk space, scheduler stopped.
 * Alerts are keyed, so a lasting problem alerts once until it is read.
 */
class SystemMonitor
{
    /** check key => [alert key, title, message] */
    private const ALERTS = [
        'backup' => ['monitor:backup', 'Backup is out of date', 'The last database backup is missing or too old. Check the scheduler and run "php artisan db:backup" on the server.'],
        'backup_verify' => ['monitor:backup-verify', 'Backup restore check failed', 'The weekly restore test of the backup failed. Run "php artisan db:verify-backup" on the server to see why.'],
        'queue' => ['monitor:queue', 'Background worker is not running', 'Queued work (emails, heavy exports) is not being processed. Start "php artisan queue:work" or Horizon on the server.'],
        'disk' => ['monitor:disk', 'Disk space is low', 'The server is running out of disk space. Free space or add storage before backups and uploads fail.'],
        'scheduler' => ['monitor:scheduler', 'Scheduler has stopped', 'Scheduled tasks (backups, housekeeping, depreciation) are not running. Check the server\'s cron entry for "php artisan schedule:run".'],
        'redis' => ['monitor:redis', 'Redis is not responding', 'Cache, queue or sessions use Redis and it does not answer. Restart Redis on the server.'],
    ];

    public function __construct(private readonly SystemHealth $health, private readonly Alerts $alerts) {}

    /**
     * Checks everything and alerts administrators about failures.
     *
     * @return list<string> the checks that failed
     */
    public function run(): array
    {
        $failed = [];
        foreach ($this->health->checks() as $key => $check) {
            if (isset(self::ALERTS[$key]) && $check->status === HealthCheck::FAILED) {
                [$alertKey, $title, $message] = self::ALERTS[$key];
                $this->alerts->toAdmins(__($title), __($message).($check->detail ? ' '.$check->detail : ''), 'danger', route('core.system.health'), $alertKey);
                $failed[] = $key;
            }
        }

        return $failed;
    }

    /**
     * The scheduler cannot report its own death, so web requests check it, at most
     * every 10 minutes, and only once it has run at least once (a stopped scheduler).
     */
    public function checkSchedulerFromWeb(): void
    {
        if (! Cache::add('monitor:scheduler-web-check', true, 600)) {
            return;
        }
        $last = app(Heartbeats::class)->last(Heartbeats::SCHEDULER);
        if ($last !== null && $last['at']->diffInMinutes(now()) > $this->health->setting('monitoring.scheduler_max_minutes')) {
            [$alertKey, $title, $message] = self::ALERTS['scheduler'];
            $this->alerts->toAdmins(__($title), __($message), 'danger', route('core.system.health'), $alertKey);
        }
    }
}
