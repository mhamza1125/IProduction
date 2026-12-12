<?php

namespace App\Support\Install;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Server checks for installing and running IProduction. Each check is
 * [label, status ('ok'|'warning'|'error'), detail]; errors stop installation.
 */
class Requirements
{
    public const PHP = '8.3.0';

    public const MYSQL = '8.0.0';

    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'sodium', 'json', 'ctype', 'fileinfo', 'tokenizer', 'xml', 'zip', 'gd', 'intl', 'bcmath'];

    /** @return list<array{0: string, 1: string, 2: string}> */
    public function check(bool $withDatabase = true): array
    {
        $out = [];
        $out[] = ['PHP '.self::PHP.' or newer', version_compare(PHP_VERSION, self::PHP, '>=') ? 'ok' : 'error', PHP_VERSION];
        foreach (self::EXTENSIONS as $ext) {
            $out[] = ["PHP extension {$ext}", extension_loaded($ext) ? 'ok' : (in_array($ext, ['intl', 'bcmath'], true) ? 'warning' : 'error'), extension_loaded($ext) ? 'loaded' : 'missing'];
        }
        foreach (['storage', 'storage/app', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $dir) {
            $path = base_path($dir);
            $out[] = ["Writable {$dir}", is_dir($path) && is_writable($path) ? 'ok' : 'error', $path];
        }
        $out[] = ['mysqldump (backups and updates)', $this->hasBinary('mysqldump') ? 'ok' : 'warning', $this->hasBinary('mysqldump') ? 'found' : 'not found on PATH'];

        if ($withDatabase) {
            try {
                $version = (string) DB::selectOne('select version() as v')->v;
                $numeric = preg_replace('/[^0-9.].*$/', '', $version) ?: '0';
                $out[] = ['MySQL '.self::MYSQL.' or newer', version_compare($numeric, self::MYSQL, '>=') ? 'ok' : 'error', $version];
            } catch (Throwable $e) {
                $out[] = ['Database connection', 'error', $e->getMessage()];
            }
        }

        $queue = (string) config('queue.default');
        $out[] = ['Queue', $queue === 'sync' ? 'warning' : 'ok', $queue === 'redis' ? 'redis (run Horizon as a service)' : $queue.' (run "php artisan queue:work" as a service)'];
        if ($queue === 'redis' || config('cache.default') === 'redis') {
            try {
                app('redis')->connection()->ping();
                $out[] = ['Redis', 'ok', 'reachable'];
            } catch (Throwable $e) {
                $out[] = ['Redis', 'error', $e->getMessage()];
            }
        }
        $out[] = ['Scheduler', 'warning', 'Add the cron entry: * * * * * php '.base_path('artisan').' schedule:run'];

        return $out;
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $checks */
    public static function passes(array $checks): bool
    {
        return collect($checks)->every(fn ($c) => $c[1] !== 'error');
    }

    private function hasBinary(string $name): bool
    {
        $path = (string) getenv('PATH');
        foreach (explode(PATH_SEPARATOR, $path) as $dir) {
            if ($dir !== '' && is_executable($dir.DIRECTORY_SEPARATOR.$name)) {
                return true;
            }
        }

        return false;
    }
}
