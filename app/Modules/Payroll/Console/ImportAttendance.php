<?php

namespace App\Modules\Payroll\Console;

use App\Modules\Payroll\Services\AttendanceDevices;
use Illuminate\Console\Command;

/** Imports new attendance files from each device's folder (Y4). */
class ImportAttendance extends Command
{
    protected $signature = 'attendance:import';

    protected $description = 'Import new attendance device files from the configured folders';

    public function handle(AttendanceDevices $devices): int
    {
        $this->info($devices->importFolders().' file(s) imported.');

        return self::SUCCESS;
    }
}
