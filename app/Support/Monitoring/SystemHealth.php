<?php

namespace App\Support\Monitoring;

use App\Modules\Core\Services\Settings;
use App\Support\Licensing\Licensing;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Health of a self-hosted installation (P18): versions, disk, queue worker,
 * scheduler, failed jobs, backups and their restore check, database size,
 * recent errors, app and licence. Used by Settings › System health, the
 * monitor that raises alerts, /up and the support bundle.
 */
class SystemHealth
{
    public const DEFAULTS = [
        'monitoring.disk_min_gb' => 5,
        'monitoring.backup_max_hours' => 26,
        'monitoring.verify_max_days' => 8,
        'monitoring.scheduler_max_minutes' => 10,
        'monitoring.queue_max_minutes' => 15,
    ];

    public function __construct(private readonly Heartbeats $heartbeats, private readonly Settings $settings, private readonly Redactor $redactor) {}

    public function setting(string $key): int
    {
        try {
            return max(1, (int) $this->settings->get($key, self::DEFAULTS[$key]));
        } catch (Throwable) {
            return self::DEFAULTS[$key];
        }
    }

    /** @return array<string, HealthCheck> */
    public function checks(): array
    {
        $checks = [];
        foreach (['php', 'database', 'redis', 'disk', 'scheduler', 'queue', 'failed_jobs', 'backup', 'backup_verify', 'database_size', 'errors', 'version', 'license'] as $key) {
            try {
                $check = $this->{'check'.str_replace('_', '', ucwords($key, '_'))}();
            } catch (Throwable $e) {
                $check = new HealthCheck($key, ucfirst(str_replace('_', ' ', $key)), HealthCheck::FAILED, __('Check failed'), mb_substr($e->getMessage(), 0, 300));
            }
            if ($check !== null) {
                $checks[$key] = $check;
            }
        }

        return $checks;
    }

    /** One check by key (null when it does not apply, e.g. Redis unused). */
    public function only(string $key): ?HealthCheck
    {
        return $this->{'check'.str_replace('_', '', ucwords($key, '_'))}();
    }

    /**
     * Whether anything needs attention.
     *
     * @param  array<string, HealthCheck>  $checks
     */
    public static function worst(array $checks): string
    {
        $statuses = array_map(fn (HealthCheck $c) => $c->status, $checks);

        return in_array(HealthCheck::FAILED, $statuses, true) ? HealthCheck::FAILED : (in_array(HealthCheck::WARNING, $statuses, true) ? HealthCheck::WARNING : HealthCheck::OK);
    }

    private function checkPhp(): HealthCheck
    {
        return new HealthCheck('php', __('PHP'), version_compare(PHP_VERSION, '8.3.0', '>=') ? HealthCheck::OK : HealthCheck::FAILED, PHP_VERSION,
            __('Memory limit :m, max upload :u', ['m' => ini_get('memory_limit'), 'u' => ini_get('upload_max_filesize')]));
    }

    private function checkDatabase(): HealthCheck
    {
        $version = (string) (DB::selectOne('select version() as v')->v ?? '?');

        return new HealthCheck('database', __('Database'), HealthCheck::OK, DB::connection()->getDriverName().' '.$version);
    }

    private function checkRedis(): ?HealthCheck
    {
        $uses = collect([config('cache.default'), config('queue.default'), config('session.driver')])->contains('redis');
        if (! $uses) {
            return null;
        }
        $pong = Redis::connection()->ping();

        return new HealthCheck('redis', __('Redis'), $pong ? HealthCheck::OK : HealthCheck::FAILED, $pong ? __('Responding') : __('Not responding'));
    }

    private function checkDisk(): HealthCheck
    {
        $free = (float) @disk_free_space(storage_path());
        $total = (float) @disk_total_space(storage_path());
        $min = $this->setting('monitoring.disk_min_gb');
        $gb = $free / 1024 ** 3;

        return new HealthCheck('disk', __('Disk space'), $gb < $min ? HealthCheck::FAILED : ($gb < $min * 2 ? HealthCheck::WARNING : HealthCheck::OK),
            __(':free GB free of :total GB', ['free' => number_format($gb, 1), 'total' => number_format($total / 1024 ** 3, 1)]),
            __('Alert below :min GB.', ['min' => $min]));
    }

    private function checkScheduler(): HealthCheck
    {
        return $this->heartbeatCheck(Heartbeats::SCHEDULER, __('Scheduler'), $this->setting('monitoring.scheduler_max_minutes'),
            __('Add the cron entry: * * * * * php artisan schedule:run'));
    }

    private function checkQueue(): HealthCheck
    {
        if (config('queue.default') === 'sync') {
            return new HealthCheck('queue', __('Queue worker'), HealthCheck::OK, __('Jobs run immediately (sync)'));
        }

        return $this->heartbeatCheck(Heartbeats::QUEUE, __('Queue worker'), $this->setting('monitoring.queue_max_minutes'),
            __('Start the worker: php artisan queue:work (or Horizon).'));
    }

    private function heartbeatCheck(string $key, string $label, int $maxMinutes, string $fix): HealthCheck
    {
        $last = $this->heartbeats->last($key);
        if ($last === null) {
            return new HealthCheck($key, $label, HealthCheck::WARNING, __('Never seen'), $fix);
        }
        $minutes = (int) $last['at']->diffInMinutes(now());

        return new HealthCheck($key, $label, $minutes > $maxMinutes ? HealthCheck::FAILED : HealthCheck::OK,
            __('Last run :when', ['when' => $last['at']->diffForHumans()]), $minutes > $maxMinutes ? $fix : null);
    }

    private function checkFailedJobs(): HealthCheck
    {
        $day = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $all = DB::table('failed_jobs')->count();

        return new HealthCheck('failed_jobs', __('Failed background jobs'), $day > 0 ? HealthCheck::WARNING : HealthCheck::OK,
            __(':day in the last 24 hours, :all kept', ['day' => $day, 'all' => $all]));
    }

    /**
     * The newest backup file.
     *
     * @return array{file: string, at: int, size: int}|null
     */
    public function latestBackup(): ?array
    {
        $files = File::glob(rtrim((string) config('iproduction.backup.path'), '/').'/*.sql.gz');
        if ($files === []) {
            return null;
        }
        usort($files, fn ($a, $b) => File::lastModified($b) <=> File::lastModified($a));

        return ['file' => basename($files[0]), 'at' => File::lastModified($files[0]), 'size' => File::size($files[0])];
    }

    private function checkBackup(): HealthCheck
    {
        $latest = $this->latestBackup();
        $max = $this->setting('monitoring.backup_max_hours');
        if ($latest === null) {
            return new HealthCheck('backup', __('Last backup'), HealthCheck::FAILED, __('No backup found'), __('Run php artisan db:backup and check the scheduler.'));
        }
        $hours = (now()->getTimestamp() - $latest['at']) / 3600;
        $when = Carbon::createFromTimestamp($latest['at']);

        return new HealthCheck('backup', __('Last backup'), $hours > $max ? HealthCheck::FAILED : HealthCheck::OK,
            __(':when (:size MB)', ['when' => $when->diffForHumans(), 'size' => number_format($latest['size'] / 1024 ** 2, 1)]),
            $hours > $max ? __('Older than :h hours.', ['h' => $max]) : null);
    }

    private function checkBackupVerify(): HealthCheck
    {
        $last = $this->heartbeats->last(Heartbeats::BACKUP_VERIFY);
        if ($last === null) {
            return new HealthCheck('backup_verify', __('Last restore check'), HealthCheck::WARNING, __('Never run'), __('Runs weekly: php artisan db:verify-backup'));
        }
        $stale = $last['at']->diffInDays(now()) > $this->setting('monitoring.verify_max_days');
        $status = $last['status'] !== 'ok' ? HealthCheck::FAILED : ($stale ? HealthCheck::WARNING : HealthCheck::OK);

        return new HealthCheck('backup_verify', __('Last restore check'), $status,
            ($last['status'] === 'ok' ? __('Passed') : __('Failed')).' · '.$last['at']->diffForHumans(), $last['detail']);
    }

    private function checkDatabaseSize(): HealthCheck
    {
        $bytes = (int) (DB::selectOne('select coalesce(sum(data_length + index_length), 0) as b from information_schema.tables where table_schema = database()')->b ?? 0);

        return new HealthCheck('database_size', __('Database size'), HealthCheck::INFO, number_format($bytes / 1024 ** 2, 1).' MB');
    }

    private function checkErrors(): HealthCheck
    {
        $recent = $this->recentErrors(5);

        return new HealthCheck('errors', __('Errors in the log (24 hours)'), $recent['count'] > 0 ? HealthCheck::WARNING : HealthCheck::OK,
            (string) $recent['count'], implode("\n", $recent['messages']) ?: null);
    }

    private function checkVersion(): HealthCheck
    {
        return new HealthCheck('version', __('IProduction version'), HealthCheck::INFO, (string) config('iproduction.version'), 'Laravel '.app()->version());
    }

    private function checkLicense(): HealthCheck
    {
        $licensing = app(Licensing::class);
        $license = $licensing->current();
        $error = $licensing->installed() ? $licensing->error() : null;

        return new HealthCheck('license', __('Licence'), $error !== null ? HealthCheck::FAILED : HealthCheck::INFO,
            $license === null ? __('Not installed') : $license->company.' · '.$license->edition.($license->supportUntil ? ' · '.__('support until :d', ['d' => $license->supportUntil->format('d-m-Y')]) : ''), $error);
    }

    /**
     * Errors logged in the last 24 hours (ERROR and above), newest last, secrets removed.
     *
     * @return array{count: int, messages: list<string>}
     */
    public function recentErrors(int $keep = 5): array
    {
        $since = now()->subDay();
        $count = 0;
        $messages = [];
        foreach ($this->logFiles() as $file) {
            foreach (explode("\n", $this->tail($file, 2 * 1024 * 1024)) as $line) {
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+\w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s?(.*)$/', $line, $m)
                    && Carbon::parse($m[1])->greaterThanOrEqualTo($since)) {
                    $count++;
                    $messages[] = $m[1].' '.$m[2].': '.mb_substr($this->redactor->clean($m[3]), 0, 240);
                }
            }
        }

        return ['count' => $count, 'messages' => array_slice($messages, -$keep)];
    }

    /** @return list<string> newest log files first */
    public function logFiles(): array
    {
        // The folder of the configured log file (storage/logs unless moved).
        $dir = dirname((string) config('logging.channels.single.path', storage_path('logs/laravel.log')));
        $files = File::glob($dir.'/*.log');
        usort($files, fn ($a, $b) => File::lastModified($b) <=> File::lastModified($a));

        return array_slice($files, 0, 3);
    }

    /** The last $bytes of a file, starting at a line boundary. */
    public function tail(string $file, int $bytes): string
    {
        $size = (int) @filesize($file);
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return '';
        }
        fseek($handle, max(0, $size - $bytes));
        $data = (string) stream_get_contents($handle);
        fclose($handle);

        return $size > $bytes ? (string) substr($data, (int) strpos($data, "\n") + 1) : $data;
    }
}
