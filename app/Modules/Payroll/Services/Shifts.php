<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\Holiday;
use App\Modules\Payroll\Models\Shift;
use App\Modules\People\Models\Employee;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Which shift applies to an employee: their own, else their department's, else the company
 * default; and the month's working days (days less weekly offs and public holidays).
 */
class Shifts
{
    /** @return array{shift: Shift|null, level: string} level: employee | department | company | none */
    public function resolve(Employee $employee): array
    {
        if ($employee->getAttribute('shift_id') !== null && ($shift = Shift::query()->where('is_active', true)->find($employee->getAttribute('shift_id')))) {
            return ['shift' => $shift, 'level' => 'employee'];
        }
        if ($employee->department_id !== null) {
            $id = DB::table('department_shifts')->where('department_id', $employee->department_id)->value('shift_id');
            if ($id !== null && ($shift = Shift::query()->where('is_active', true)->find($id))) {
                return ['shift' => $shift, 'level' => 'department'];
            }
        }
        $default = Shift::query()->where('is_active', true)->where('is_default', true)->orderBy('id')->first();

        return ['shift' => $default, 'level' => $default ? 'company' : 'none'];
    }

    /**
     * Weekly off days as ISO numbers (1 Monday … 7 Sunday), from Pay setup.
     *
     * @return list<int>
     */
    public function weeklyOffs(): array
    {
        $value = (string) app(Settings::class)->get('attendance.weekly_off_days', '7');

        return array_values(array_filter(array_map('intval', explode(',', $value)), fn ($d) => $d >= 1 && $d <= 7));
    }

    /**
     * The month's calendar: working days, weekly offs and public holidays.
     *
     * @return array{working: int, offs: int, holidays: int}
     */
    public function monthDays(CarbonInterface $month): array
    {
        $start = CarbonImmutable::instance($month)->startOfMonth();
        $holidays = Holiday::query()->whereBetween('holiday_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->pluck('holiday_date')->map(fn ($d) => $d->toDateString())->all();
        $offs = $this->weeklyOffs();
        $out = ['working' => 0, 'offs' => 0, 'holidays' => 0];
        for ($day = $start; $day->month === $start->month; $day = $day->addDay()) {
            match (true) {
                in_array($day->dayOfWeekIso, $offs, true) => $out['offs']++,
                in_array($day->toDateString(), $holidays, true) => $out['holidays']++,
                default => $out['working']++,
            };
        }

        return $out;
    }
}
