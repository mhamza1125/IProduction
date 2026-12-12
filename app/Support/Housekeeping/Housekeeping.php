<?php

namespace App\Support\Housekeeping;

use App\Models\Activity;
use App\Models\HousekeepingRun;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Daily housekeeping (P17, `housekeeping:run`): each rule deletes data past
 * its retention period and the result is recorded in `housekeeping_runs`
 * (Settings › Housekeeping). Rules are keyed, so modules can add their own
 * with Housekeeping::rule() and repeated boots do not register twice.
 * Backups are never touched here: db:backup prunes them itself and always
 * keeps at least its retention's worth of files.
 */
class Housekeeping
{
    /** @var array<string, array{label: string, run: Closure(RetentionPolicy): int}> */
    private static array $rules = [];

    /** @param  Closure(RetentionPolicy): int  $run  returns the number of rows or files removed */
    public static function rule(string $key, string $label, Closure $run): void
    {
        self::$rules[$key] = ['label' => $label, 'run' => $run];
    }

    /** @return array<string, string> key => label */
    public static function rules(): array
    {
        self::registerDefaults();

        return array_map(fn ($r) => $r['label'], self::$rules);
    }

    public function __construct(private readonly RetentionPolicy $policy) {}

    /**
     * Runs every rule (or the given ones); a failing rule is recorded and the rest still run.
     *
     * @param  list<string>|null  $only
     * @return array<string, array{removed: int, error: string|null}>
     */
    public function run(?array $only = null, string $trigger = 'schedule'): array
    {
        self::registerDefaults();
        $results = [];
        foreach (self::$rules as $key => $rule) {
            if ($only !== null && ! in_array($key, $only, true)) {
                continue;
            }
            $started = microtime(true);
            try {
                $results[$key] = ['removed' => ($rule['run'])($this->policy), 'error' => null];
            } catch (Throwable $e) {
                report($e);
                $results[$key] = ['removed' => 0, 'error' => mb_substr($e->getMessage(), 0, 500)];
            }
            HousekeepingRun::query()->create([
                'rule' => $key, 'removed' => $results[$key]['removed'], 'error' => $results[$key]['error'],
                'trigger' => $trigger, 'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'user_id' => $trigger === 'manual' ? auth()->id() : null,
            ]);
        }

        return $results;
    }

    private static function registerDefaults(): void
    {
        if (isset(self::$rules['activity_log'])) {
            return;
        }
        self::rule('activity_log', 'Audit log (posted documents always kept)', fn () => (new Activity)->pruneAll());
        self::rule('notifications', 'Read notifications', fn (RetentionPolicy $p) => self::deleteInChunks(
            DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', now()->subDays($p->get('retention.notifications_days')))));
        self::rule('failed_jobs', 'Failed queue jobs', fn (RetentionPolicy $p) => self::deleteInChunks(
            DB::table('failed_jobs')->where('failed_at', '<', now()->subDays($p->get('retention.failed_jobs_days')))));
        self::rule('sessions', 'Expired sign-in sessions', fn () => config('session.driver') === 'database'
            ? self::deleteInChunks(DB::table((string) config('session.table', 'sessions'))->where('last_activity', '<', now()->subMinutes(max(5, (int) config('session.lifetime')))->getTimestamp()))
            : 0);
        self::rule('temp_files', 'Temporary upload and export files', fn (RetentionPolicy $p) => self::deleteOldFiles(
            [Storage::disk('local')->path('livewire-tmp'), (string) config('excel.temporary_files.local_path', storage_path('framework/cache/laravel-excel'))],
            $p->get('retention.temp_files_hours')));
        self::rule('housekeeping_runs', 'Housekeeping history older than 2 years', fn () => (new HousekeepingRun)->pruneAll());
    }

    /** Deletes in batches so a large table is never locked for long. */
    private static function deleteInChunks(Builder $query): int
    {
        $total = 0;
        do {
            $ids = (clone $query)->limit(1000)->pluck('id')->all();
            $total += $ids === [] ? 0 : (clone $query)->whereIn('id', $ids)->delete();
        } while (count($ids) === 1000);

        return $total;
    }

    /** @param  list<string>  $dirs */
    private static function deleteOldFiles(array $dirs, int $hours): int
    {
        $cutoff = now()->subHours($hours)->getTimestamp();
        $removed = 0;
        foreach ($dirs as $dir) {
            if ($dir === '' || ! File::isDirectory($dir)) {
                continue;
            }
            foreach (File::allFiles($dir) as $file) {
                if ($file->getMTime() < $cutoff && File::delete($file->getPathname())) {
                    $removed++;
                }
            }
        }

        return $removed;
    }
}
