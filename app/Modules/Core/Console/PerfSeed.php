<?php

namespace App\Modules\Core\Console;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\VolumeSeeder;
use Illuminate\Console\Command;

/**
 * Builds a large-factory database for performance work (P19): the demo company
 * plus five years of volume (VolumeSeeder). It wipes the database, so it only
 * runs on a database whose name ends in "_perf", and never in production.
 */
class PerfSeed extends Command
{
    protected $signature = 'perf:seed {--scale=1 : Fraction of the full volume (0.01 for a quick run)}';

    protected $description = 'Wipe a *_perf database and fill it with five years of large-factory data';

    public function handle(): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (app()->isProduction() || ! str_ends_with($database, '_perf')) {
            $this->error('perf:seed only runs outside production, on a database whose name ends in "_perf" (now: '.$database.').');

            return self::FAILURE;
        }
        $started = microtime(true);
        $this->call('migrate:fresh', ['--force' => true]);
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);

        $this->info('Adding volume…');
        $seeder = $this->laravel->make(VolumeSeeder::class);
        $seeder->scale = max(0.001, (float) $this->option('scale'));
        $seeder->setCommand($this)->__invoke();

        $this->call('stock:rebuild-balances');
        $this->info(sprintf('Done in %.0f s.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
