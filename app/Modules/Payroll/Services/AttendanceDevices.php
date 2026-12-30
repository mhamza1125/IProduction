<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Attendance\AttendanceDriver;
use App\Modules\Payroll\Models\AttendanceDay;
use App\Modules\Payroll\Models\AttendanceDevice;
use App\Modules\Payroll\Models\AttendanceDeviceUser;
use App\Modules\Payroll\Models\AttendanceImport;
use App\Modules\Payroll\Models\AttendancePunch;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Models\Shift;
use App\Modules\Payroll\Support\PayrollPolicy;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Attendance devices (Y4): import punches through a driver, map device user
 * numbers to employees, correct punches (void or add, with a reason), work
 * out daily attendance from the shift settings, and roll it up into the
 * month's attendance used by payroll.
 */
class AttendanceDevices
{
    /** Shift settings with their defaults. */
    public const SHIFT = ['attendance.shift_start' => '09:00', 'attendance.shift_end' => '17:00', 'attendance.early_grace_minutes' => 0, 'attendance.overtime_after_minutes' => 30];

    /** @var array<string, class-string<AttendanceDriver>> */
    private static array $drivers = [];

    public function __construct(private readonly Settings $settings, private readonly Attendance $attendance) {}

    /** @param  class-string<AttendanceDriver>  $class */
    public static function driver(string $class): void
    {
        self::$drivers[app($class)->key()] = $class;
    }

    /** @return array<string, AttendanceDriver> */
    public function drivers(): array
    {
        return array_map(fn ($c) => app($c), self::$drivers);
    }

    public function driverFor(AttendanceDevice $device): AttendanceDriver
    {
        return isset(self::$drivers[$device->driver]) ? app(self::$drivers[$device->driver]) : throw new DocumentException('Unknown device type.');
    }

    /** Imports a file; punches already imported are skipped. */
    public function import(AttendanceDevice $device, string $path, string $fileName, string $trigger = 'manual'): AttendanceImport
    {
        $driver = $this->driverFor($device);
        $hash = (string) hash_file('sha256', $path);

        return DB::transaction(function () use ($device, $driver, $path, $fileName, $trigger, $hash) {
            $log = AttendanceImport::query()->create(['attendance_device_id' => $device->id, 'file_name' => mb_substr($fileName, 0, 255), 'file_hash' => $hash,
                'trigger' => $trigger, 'created_by' => auth()->id()]);
            $map = $device->users()->pluck('employee_id', 'device_user_id')->all();
            $counts = ['rows_read' => 0, 'added' => 0, 'duplicates' => 0, 'unmapped' => 0];
            $errors = [];
            $touched = [];
            foreach ($driver->read($path, $device->settings ?? []) as $row) {
                if (isset($row['error'])) {
                    if (count($errors) < 200) {
                        $errors[] = $row['error'];
                    }

                    continue;
                }
                $counts['rows_read']++;
                $user = mb_substr($row['user'], 0, 50);
                if (! array_key_exists($user, $map)) {
                    AttendanceDeviceUser::query()->firstOrCreate(['attendance_device_id' => $device->id, 'device_user_id' => $user]);
                    $map[$user] = null;
                }
                $employee = $map[$user];
                $inserted = DB::table('attendance_punches')->insertOrIgnore([
                    'attendance_device_id' => $device->id, 'device_user_id' => $user, 'employee_id' => $employee, 'punched_at' => $row['at']->format('Y-m-d H:i:s'),
                    'source' => 'device', 'attendance_import_id' => $log->id, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($inserted === 0) {
                    $counts['duplicates']++;

                    continue;
                }
                $counts['added']++;
                if ($employee === null) {
                    $counts['unmapped']++;
                } else {
                    $touched[$employee][$row['at']->toDateString()] = true;
                }
            }
            $log->update($counts + ['errors' => $errors ?: null]);
            $device->forceFill(['last_imported_at' => now()])->save();
            foreach ($touched as $employeeId => $dates) {
                $this->recompute((int) $employeeId, array_keys($dates));
            }

            return $log;
        });
    }

    /** Maps a device user number to an employee and links the punches already imported. */
    public function map(AttendanceDeviceUser $deviceUser, ?int $employeeId): void
    {
        if ($employeeId !== null && ! Employee::query()->whereKey($employeeId)->exists()) {
            throw new DocumentException('Choose an employee.');
        }
        DB::transaction(function () use ($deviceUser, $employeeId) {
            $old = $deviceUser->employee_id;
            $deviceUser->update(['employee_id' => $employeeId]);
            $punches = AttendancePunch::query()->where('attendance_device_id', $deviceUser->attendance_device_id)->where('device_user_id', $deviceUser->device_user_id);
            $dates = (clone $punches)->get(['punched_at'])->map(fn ($p) => $p->punched_at->toDateString())->unique()->values()->all();
            $punches->update(['employee_id' => $employeeId]);
            foreach (array_filter([$old, $employeeId]) as $id) {
                $this->recompute((int) $id, $dates);
            }
        });
    }

    /** Adds a missing punch by hand (needs a reason; logged). */
    public function addPunch(int $employeeId, CarbonInterface $at, string $reason): AttendancePunch
    {
        $this->requireReason($reason);
        if (! Employee::query()->whereKey($employeeId)->exists()) {
            throw new DocumentException('Choose an employee.');
        }

        return DB::transaction(function () use ($employeeId, $at, $reason) {
            $punch = AttendancePunch::query()->create(['employee_id' => $employeeId, 'punched_at' => $at, 'source' => 'manual', 'reason' => trim($reason), 'created_by' => auth()->id()]);
            activity('payroll')->performedOn($punch)->event('created')->withProperties(['reason' => $reason, 'at' => $at->format('Y-m-d H:i')])->log('Manual punch added');
            $this->recompute($employeeId, [$at->toDateString()]);

            return $punch;
        });
    }

    /** Voids a wrong punch; the original stays on record (needs a reason; logged). */
    public function voidPunch(AttendancePunch $punch, string $reason): void
    {
        $this->requireReason($reason);
        if ($punch->voided_at !== null) {
            throw new DocumentException('This punch is already voided.');
        }
        DB::transaction(function () use ($punch, $reason) {
            $punch->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => trim($reason)]);
            if ($punch->employee_id) {
                $this->recompute($punch->employee_id, [$punch->punched_at->toDateString()]);
            }
        });
    }

    /** @param  list<string>  $dates  Y-m-d */
    public function recompute(int $employeeId, array $dates): void
    {
        $employee = Employee::query()->find($employeeId);
        if ($employee === null) {
            return;
        }
        $policyGrace = PayrollPolicy::for(app(Payrolls::class)->policyIdFor($employee))->lateGraceMinutes;
        $shift = app(Shifts::class)->resolve($employee)['shift'];
        $overnight = $shift?->isOvernight() ?? false;
        if ($overnight) {
            // A night shift's morning punches belong to the day the shift started.
            $dates = [...$dates, ...array_map(fn ($d) => CarbonImmutable::parse($d)->subDay()->toDateString(), $dates)];
        }
        foreach (array_unique($dates) as $date) {
            [$from, $to] = $this->window($date, $shift);
            $times = AttendancePunch::query()->where('employee_id', $employeeId)->whereNull('voided_at')
                ->whereBetween('punched_at', [$from, $to])->orderBy('punched_at')->pluck('punched_at');
            if ($times->isEmpty()) {
                AttendanceDay::query()->where('employee_id', $employeeId)->whereDate('work_date', $date)->delete();

                continue;
            }
            AttendanceDay::query()->updateOrCreate(['employee_id' => $employeeId, 'work_date' => $date],
                $this->day($date, $times->map(fn ($t) => CarbonImmutable::instance($t))->all(), $policyGrace, $shift));
        }
    }

    /**
     * The punches that belong to a work date: the calendar day, or for a night shift from four
     * hours before it starts to six hours after it ends the next morning.
     *
     * @return array{0: string, 1: string}
     */
    private function window(string $date, ?Shift $shift): array
    {
        if ($shift === null || ! $shift->isOvernight()) {
            return [$date.' 00:00:00', $date.' 23:59:59'];
        }
        $start = CarbonImmutable::parse($date.' '.$shift->start_time)->subHours(4);
        $end = CarbonImmutable::parse($date.' '.$shift->end_time)->addDay()->addHours(6);

        return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
    }

    /**
     * Works out one day: first in, last out, late, early leave and overtime against the
     * employee's shift (or Settings › Attendance without one); one punch only is a missing punch.
     *
     * @param  list<CarbonImmutable>  $times  sorted
     * @return array<string, mixed>
     */
    public function day(string $date, array $times, int $lateGrace, ?Shift $shift = null): array
    {
        $start = CarbonImmutable::parse($date.' '.($shift !== null ? $shift->start_time : $this->setting('attendance.shift_start')));
        $end = CarbonImmutable::parse($date.' '.($shift !== null ? $shift->end_time : $this->setting('attendance.shift_end')));
        if ($shift?->isOvernight()) {
            $end = $end->addDay();
        }
        // The shift's own grace, else the payroll policy's.
        $lateGrace = $shift !== null && $shift->late_grace_minutes > 0 ? $shift->late_grace_minutes : $lateGrace;
        $earlyGrace = $shift !== null ? $shift->early_grace_minutes : (int) $this->setting('attendance.early_grace_minutes');
        $overtimeAfter = $shift !== null ? $shift->overtime_after_minutes : (int) $this->setting('attendance.overtime_after_minutes');
        $in = $times[0];
        $out = count($times) > 1 ? $times[count($times) - 1] : null;
        $late = max(0, (int) $start->diffInMinutes($in, false));
        $late = $late > $lateGrace ? $late : 0;
        $early = $out ? max(0, (int) $out->diffInMinutes($end, false)) : 0;
        $early = $early > $earlyGrace ? $early : 0;
        $overtime = $out ? max(0, (int) $end->diffInMinutes($out, false)) : 0;
        $overtime = $overtime >= max(1, $overtimeAfter) ? $overtime : 0;

        return ['first_in' => $in->format('H:i:s'), 'last_out' => $out?->format('H:i:s'), 'punches' => count($times),
            'worked_minutes' => $out ? (int) $in->diffInMinutes($out) : 0, 'late_minutes' => min(65535, $late), 'early_minutes' => min(65535, $early),
            'overtime_minutes' => min(65535, $overtime), 'status' => $out ? AttendanceDay::PRESENT : AttendanceDay::MISSING_PUNCH];
    }

    /**
     * Puts the month's device attendance into the monthly attendance used by
     * payroll: working days, days off, days present, absent days (working days not
     * present and not on leave; payroll deducts them as unpaid), late and early-leave
     * hours and counts, overtime hours. Leave and rest-day fields are kept. Days with a missing punch count as
     * present but are listed for checking.
     *
     * @return int employees updated
     */
    public function applyToMonth(CarbonInterface $month): int
    {
        $month = Carbon::parse($month)->startOfMonth();
        $days = AttendanceDay::query()->whereBetween('work_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->get()->groupBy('employee_id');
        $calendar = app(Shifts::class)->monthDays($month);
        $rows = [];
        foreach ($days as $employeeId => $list) {
            $existing = AttendanceSummary::query()->where('employee_id', $employeeId)->whereDate('month', $month)->first();
            $base = $existing ? $existing->only([...AttendanceSummary::FIELDS, 'notes']) : [];
            $late = $list->filter(fn ($d) => $d->late_minutes > 0);
            $early = $list->filter(fn ($d) => $d->early_minutes > 0);
            // Absence: working days (less weekly offs and public holidays) not present and not on leave.
            $present = $list->count();
            $leave = Decimal::add((string) ($base['paid_leaves'] ?? '0') ?: '0', (string) ($base['unpaid_leaves'] ?? '0') ?: '0');
            $absent = Decimal::sub((string) $calendar['working'], Decimal::add((string) $present, $leave));
            $absent = Decimal::isNegative($absent) ? '0' : $absent;
            $rows[(int) $employeeId] = array_merge($base, [
                'working_days' => (string) $calendar['working'],
                'days_off' => (string) ($calendar['offs'] + $calendar['holidays']),
                'days_present' => (string) $present,
                'absent_days' => Decimal::round($absent, 2),
                'late_count' => (string) $late->count(),
                'late_hours' => Decimal::round(Decimal::div((string) $late->sum('late_minutes'), '60', 4), 2),
                'early_count' => (string) $early->count(),
                'early_hours' => Decimal::round(Decimal::div((string) $early->sum('early_minutes'), '60', 4), 2),
                'overtime_hours' => Decimal::round(Decimal::div((string) $list->sum('overtime_minutes'), '60', 4), 2),
            ]);
        }

        return $this->attendance->saveMonth($month, $rows);
    }

    /** Imports new files from each active device's folder (scheduled). @return int files imported */
    public function importFolders(): int
    {
        $count = 0;
        foreach (AttendanceDevice::query()->where('is_active', true)->whereNotNull('import_path')->get() as $device) {
            $folder = $this->folder($device);
            if ($folder === null || ! is_dir($folder)) {
                continue;
            }
            foreach (glob(rtrim($folder, '/').'/*') ?: [] as $file) {
                if (! is_file($file) || AttendanceImport::query()->where('attendance_device_id', $device->id)->where('file_hash', hash_file('sha256', $file))->exists()) {
                    continue;
                }
                $this->import($device, $file, basename($file), 'scheduled');
                $count++;
            }
        }

        return $count;
    }

    /**
     * The device's import folder: a sub-folder of storage/app/attendance only,
     * so a setting can never make the import read other server files.
     */
    public function folder(AttendanceDevice $device): ?string
    {
        $name = (string) $device->import_path;

        return preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1 ? storage_path('app/attendance/'.$name) : null;
    }

    public function setting(string $key): string
    {
        return (string) $this->settings->get($key, self::SHIFT[$key] ?? null);
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 255) {
            throw new DocumentException('Give a reason of up to 255 characters.');
        }
    }
}
