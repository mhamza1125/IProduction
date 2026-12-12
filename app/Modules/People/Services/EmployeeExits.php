<?php

namespace App\Modules\People\Services;

use App\Modules\People\Models\Employee;
use Carbon\CarbonInterface;

/** Records that an employee left (P26): exit date and deactivated, logged on the employee. */
class EmployeeExits
{
    public function leave(Employee $employee, CarbonInterface $exitDate): void
    {
        $employee->fill(['exit_date' => $exitDate->format('Y-m-d'), 'is_active' => false])->save();
    }
}
