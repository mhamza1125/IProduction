<?php

namespace App\Modules\Core\Console;

use App\Support\Install\UpdatePackage;
use App\Support\Licensing\LicenseException;
use App\Support\Licensing\Licensing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Applies a signed update package, offline:
 *  1. verify the package (signature, version order, licence support, file hashes);
 *  2. maintenance mode; 3. backup + verify the backup (db:backup, db:verify-backup);
 *  4. copy the new files (replaced files are kept for rollback); 5. migrate;
 *  6. clear caches; 7. smoke check; 8. leave maintenance mode.
 * On a failure after step 2 it stops, stays in maintenance mode and prints the exact restore steps.
 */
class Update extends Command
{
    protected $signature = 'iproduction:update {package : Path of the update .zip}
        {--dry-run : Only check the package and show what would change}
        {--skip-backup : Do not take a backup (only for test installs)}
        {--root= : Folder of the installation (default: this one)}';

    protected $description = 'Install a signed IProduction update package';

    /** @var list<string> */
    private array $restoreSteps = [];

    public function handle(Licensing $licensing): int
    {
        $root = rtrim((string) ($this->option('root') ?: base_path()), '/');
        $current = trim((string) @file_get_contents($root.'/VERSION')) ?: (string) config('iproduction.version');
        $package = new UpdatePackage((string) $this->argument('package'));

        try {
            $package->verify($licensing->publicKey(), $current, $licensing->current());
        } catch (LicenseException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $files = $package->files();
        $this->info("Update {$current} → {$package->version()}: ".count($files).' files, '.count($package->deletions()).' removed.');
        if ($this->option('dry-run')) {
            foreach ($files as $f) {
                $this->line(' '.(File::exists($root.'/'.$f) ? 'replace' : 'add    ').' '.$f);
            }
            foreach ($package->deletions() as $f) {
                $this->line(' remove  '.$f);
            }
            $this->info('Dry run: the package is valid. Nothing was changed.');

            return self::SUCCESS;
        }

        $rollback = storage_path('app/private/update-rollback/'.$current.'-to-'.$package->version().'-'.now()->format('YmdHis'));
        $this->restoreSteps = ['Put the site in maintenance mode if it is not: php artisan down'];

        $this->step('Maintenance mode', fn () => $this->call('down', ['--retry' => 60]) === self::SUCCESS);
        $this->restoreSteps[] = 'When restored: php artisan up';

        if ($this->option('skip-backup')) {
            $this->warn('Backup skipped (--skip-backup).');
        } else {
            $this->step('Backup', fn () => $this->call('db:backup') === self::SUCCESS);
            $backup = collect(File::glob(config('iproduction.backup.path').'/*.sql.gz'))->sortByDesc(fn ($f) => File::lastModified($f))->first();
            $this->step('Verify backup', fn () => $this->call('db:verify-backup', ['file' => $backup]) === self::SUCCESS);
            array_splice($this->restoreSteps, 1, 0, ['Restore the database: gunzip < '.$backup.' | mysql -u <user> -p '.config('database.connections.mysql.database')]);
        }

        $ok = $this->step('Copy files', function () use ($package, $root, $rollback, $current) {
            File::ensureDirectoryExists($rollback, 0750);
            File::put($rollback.'/VERSION', $current);
            foreach ([...$package->files(), ...$package->deletions()] as $f) {
                if (File::exists($root.'/'.$f)) {
                    File::ensureDirectoryExists(dirname($rollback.'/files/'.$f));
                    File::copy($root.'/'.$f, $rollback.'/files/'.$f);
                }
            }
            File::put($rollback.'/added.txt', implode("\n", array_filter($package->files(), fn ($f) => ! File::exists($root.'/'.$f))));
            array_splice($this->restoreSteps, 1, 0, ["Restore the files: copy everything in {$rollback}/files over {$root}, delete the files listed in {$rollback}/added.txt, and copy {$rollback}/VERSION to {$root}/VERSION"]);

            foreach ($package->files() as $f) {
                File::ensureDirectoryExists(dirname($root.'/'.$f));
                File::put($root.'/'.$f, $package->contents($f));
            }
            foreach ($package->deletions() as $f) {
                File::delete($root.'/'.$f);
            }
            File::put($root.'/VERSION', $package->version()."\n");

            return true;
        });

        $ok = $ok && $this->step('Migrate the database', fn () => $this->call('migrate', ['--force' => true]) === self::SUCCESS);
        $ok = $ok && $this->step('Clear caches', fn () => $this->call('optimize:clear') === self::SUCCESS);
        $ok = $ok && $this->step('Smoke check', fn () => $this->smokeCheck());

        if (! $ok) {
            return self::FAILURE;
        }
        $this->call('up');
        activity('settings')->event('updated')->withProperties(['old' => ['version' => $current], 'attributes' => ['version' => $package->version()]])->log('Installed update');
        $this->info("Updated to {$package->version()}.");

        return self::SUCCESS;
    }

    /** Runs one step; on failure prints the restore steps. */
    private function step(string $label, callable $run): bool
    {
        $this->line("→ {$label}");
        try {
            $ok = (bool) $run();
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            $ok = false;
        }
        if (! $ok) {
            $this->error("{$label} failed. The update stopped and the site stays in maintenance mode.");
            $this->line('To restore the previous version:');
            foreach ($this->restoreSteps as $i => $text) {
                $this->line(' '.($i + 1).'. '.$text);
            }
        }

        return $ok;
    }

    private function smokeCheck(): bool
    {
        DB::select('select 1');
        $pending = array_diff(
            array_map(fn ($f) => pathinfo($f, PATHINFO_FILENAME), app('migrator')->getMigrationFiles([database_path('migrations'), ...app('migrator')->paths()])),
            DB::table('migrations')->pluck('migration')->all(),
        );
        if ($pending !== []) {
            $this->error('Migrations not run: '.implode(', ', $pending));

            return false;
        }

        return Route::has('dashboard') && Route::has('login');
    }
}
