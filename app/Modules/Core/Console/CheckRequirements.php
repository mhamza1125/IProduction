<?php

namespace App\Modules\Core\Console;

use App\Support\Install\Requirements;
use Illuminate\Console\Command;

class CheckRequirements extends Command
{
    protected $signature = 'iproduction:check {--no-database : Skip the database checks}';

    protected $description = 'Check that this server can run IProduction';

    public function handle(Requirements $requirements): int
    {
        $checks = $requirements->check(! $this->option('no-database'));
        $this->table(['Check', 'Result', 'Detail'], array_map(fn ($c) => [$c[0], strtoupper($c[1]), $c[2]], $checks));

        if (! Requirements::passes($checks)) {
            $this->error('Fix the ERROR lines before installing.');

            return self::FAILURE;
        }
        $this->info('Ready.');

        return self::SUCCESS;
    }
}
