<?php

namespace App\Modules\People\Console;

use App\Modules\People\Services\SalaryHistory;
use Illuminate\Console\Command;

/** Daily (P23): pay rates whose effective date has come become the employee's current rate. */
class SyncSalaries extends Command
{
    protected $signature = 'salaries:sync';

    protected $description = 'Apply pay rates that take effect today to the employees\' current rate';

    public function handle(SalaryHistory $history): int
    {
        $this->info($history->syncAll().' employees updated.');

        return self::SUCCESS;
    }
}
