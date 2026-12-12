<?php

namespace App\Support\Monitoring;

use App\Support\Licensing\Licensing;
use App\Support\Modules\Modules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * A zip for the vendor's support (P18): health checks, versions and drivers,
 * recent log files and installed packages. Every text file goes through the
 * Redactor, so no key, password, token or email address leaves the server.
 * No business data (customers, amounts) is included.
 */
class SupportBundle
{
    public function __construct(private readonly SystemHealth $health, private readonly Redactor $redactor) {}

    /** Builds the zip in a temporary file and returns its path. */
    public function build(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed for the support bundle.');
        }
        $path = tempnam(sys_get_temp_dir(), 'iproduction-support-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the support bundle.');
        }

        $this->add($zip, 'README.txt', 'IProduction support bundle, made '.now()->toIso8601String().".\nSecrets and email addresses are replaced by [REDACTED] / [email]. No business data is included.\n");
        $this->add($zip, 'health.json', $this->json(array_map(fn (HealthCheck $c) => $c->toArray(), array_values($this->health->checks()))));
        $this->add($zip, 'environment.json', $this->json($this->environment()));
        foreach ($this->health->logFiles() as $file) {
            $this->add($zip, 'logs/'.basename($file), $this->health->tail($file, 512 * 1024));
        }
        $this->add($zip, 'packages.txt', $this->packages());
        $zip->close();

        return $path;
    }

    private function add(ZipArchive $zip, string $name, string $content): void
    {
        $zip->addFromString($name, $this->redactor->clean($content));
    }

    /** @param  array<mixed>  $data */
    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<string, mixed> */
    private function environment(): array
    {
        $license = app(Licensing::class)->current();
        $count = fn (string $table) => rescue(fn () => DB::table($table)->count(), null, false);

        return [
            'app_version' => config('iproduction.version'),
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'php_extensions' => get_loaded_extensions(),
            'php_ini' => ['memory_limit' => ini_get('memory_limit'), 'upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'), 'max_execution_time' => ini_get('max_execution_time')],
            'os' => php_uname('s').' '.php_uname('r').' '.php_uname('m'),
            'drivers' => ['database' => config('database.default'), 'cache' => config('cache.default'), 'queue' => config('queue.default'),
                'session' => config('session.driver'), 'mail' => config('mail.default'), 'filesystem' => config('filesystems.default')],
            'timezone' => config('app.timezone'),
            'locale' => app()->getLocale(),
            'edition' => app(Modules::class)->edition(),
            'modules' => app(Modules::class)->enabledKeys(),
            'licence' => $license === null ? null : ['edition' => $license->edition, 'support_until' => $license->supportUntil?->toDateString(), 'user_limit' => $license->userLimit],
            'installation_id' => app(Licensing::class)->installationId(),
            'row_counts' => collect(['users', 'items', 'item_variants', 'stock_movements', 'journals', 'journal_lines', 'sales_orders', 'invoices', 'ptcs', 'failed_jobs', 'activity_log'])
                ->mapWithKeys(fn ($t) => [$t => $count($t)])->all(),
            'last_migrations' => rescue(fn () => DB::table('migrations')->orderByDesc('id')->limit(10)->pluck('migration')->all(), [], false),
            'heartbeats' => rescue(fn () => DB::table('system_heartbeats')->get()->all(), [], false),
        ];
    }

    private function packages(): string
    {
        $file = base_path('vendor/composer/installed.json');
        if (! File::exists($file)) {
            return '';
        }
        $data = json_decode((string) File::get($file), true);
        $packages = $data['packages'] ?? $data ?? [];

        return collect(is_array($packages) ? $packages : [])->map(fn ($p) => ($p['name'] ?? '?').' '.($p['version'] ?? '?'))->sort()->implode("\n");
    }
}
