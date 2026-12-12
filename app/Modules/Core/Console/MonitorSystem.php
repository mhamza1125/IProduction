<?php

namespace App\Modules\Core\Console;

use App\Support\Monitoring\SystemMonitor;
use Illuminate\Console\Command;

/** Every 10 minutes: alert administrators about backup, queue, disk and Redis problems (P18). */
class MonitorSystem extends Command
{
    protected $signature = 'system:monitor';

    protected $description = 'Check the installation\'s health and alert administrators about problems';

    public function handle(SystemMonitor $monitor): int
    {
        $failed = $monitor->run();
        $this->line($failed === [] ? 'All checks passed.' : 'Problems: '.implode(', ', $failed));

        return self::SUCCESS;
    }
}
