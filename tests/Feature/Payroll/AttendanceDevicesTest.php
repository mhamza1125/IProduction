<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Livewire\AttendanceDays\Index as DaysScreen;
use App\Modules\Payroll\Livewire\Devices\Index as DevicesScreen;
use App\Modules\Payroll\Models\AttendanceDay;
use App\Modules\Payroll\Models\AttendanceDevice;
use App\Modules\Payroll\Models\AttendanceDeviceUser;
use App\Modules\Payroll\Models\AttendancePunch;
use App\Modules\Payroll\Models\AttendanceSummary;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->svc = app(AttendanceDevices::class);
    app(Settings::class)->setMany(['attendance.shift_start' => '09:00', 'attendance.shift_end' => '17:00', 'attendance.early_grace_minutes' => 5, 'attendance.overtime_after_minutes' => 30]);
    $this->ali = Employee::factory()->create(['name' => 'Ali']);
    $this->sara = Employee::factory()->create(['name' => 'Sara']);
    $this->zk = AttendanceDevice::query()->create(['name' => 'Gate ZK', 'driver' => 'zkteco_log', 'is_active' => true]);
    $this->csv = AttendanceDevice::query()->create(['name' => 'Office export', 'driver' => 'spreadsheet', 'is_active' => true,
        'settings' => ['user_column' => 'Emp No', 'date_column' => 'Date', 'time_column' => 'Time', 'format' => 'd/m/Y H:i']]);
});

function attFile(string $content, string $ext = 'dat'): string
{
    $path = tempnam(sys_get_temp_dir(), 'att').'.'.$ext;
    file_put_contents($path, $content);

    return $path;
}

function zkLog(): string
{
    return attFile("     1\t2026-03-02 08:58:10\t1\t0\t1\t0\n     1\t2026-03-02 17:45:00\t1\t1\t1\t0\n     2\t2026-03-02 09:25:00\t1\t0\t1\t0\n     2\t2026-03-02 16:30:00\t1\t1\t1\t0\n     3\t2026-03-02 09:00:00\t1\t0\t1\t0\n     1\t2026-03-03 09:40:00\t1\t0\t1\t0\nnot a line\n");
}

it('imports a ZKTeco log, lists unmapped users and never duplicates', function () {
    $log = $this->svc->import($this->zk, zkLog(), 'attlog.dat');
    expect($log->rows_read)->toBe(6)->and($log->added)->toBe(6)->and($log->unmapped)->toBe(6)->and($log->errors)->toHaveCount(1)
        ->and(AttendanceDeviceUser::query()->where('attendance_device_id', $this->zk->id)->whereNull('employee_id')->pluck('device_user_id')->sort()->values()->all())->toBe(['1', '2', '3']);

    $again = $this->svc->import($this->zk, zkLog(), 'attlog-copy.dat');
    expect($again->added)->toBe(0)->and($again->duplicates)->toBe(6)->and(AttendancePunch::query()->count())->toBe(6);
});

it('maps users and works out late, early leave, overtime and missing punches', function () {
    $this->svc->import($this->zk, zkLog(), 'attlog.dat');
    $users = AttendanceDeviceUser::query()->where('attendance_device_id', $this->zk->id)->get()->keyBy('device_user_id');
    $this->svc->map($users['1'], $this->ali->id);
    $this->svc->map($users['2'], $this->sara->id);

    $ali1 = AttendanceDay::query()->where('employee_id', $this->ali->id)->whereDate('work_date', '2026-03-02')->sole();
    expect($ali1->only(['first_in', 'last_out', 'late_minutes', 'early_minutes', 'overtime_minutes', 'status']))
        ->toBe(['first_in' => '08:58:10', 'last_out' => '17:45:00', 'late_minutes' => 0, 'early_minutes' => 0, 'overtime_minutes' => 45, 'status' => 'present']);
    $sara = AttendanceDay::query()->where('employee_id', $this->sara->id)->sole();
    expect($sara->late_minutes)->toBe(25)->and($sara->early_minutes)->toBe(30)->and($sara->overtime_minutes)->toBe(0);
    $ali2 = AttendanceDay::query()->where('employee_id', $this->ali->id)->whereDate('work_date', '2026-03-03')->sole();
    expect($ali2->status)->toBe('missing_punch')->and($ali2->late_minutes)->toBe(40);

    // Below the overtime threshold: no overtime.
    expect($this->svc->day('2026-03-04', [Carbon::parse('2026-03-04 09:00')->toImmutable(), Carbon::parse('2026-03-04 17:20')->toImmutable()], 0)['overtime_minutes'])->toBe(0);
});

it('corrects punches with a reason and keeps the original', function () {
    $this->svc->import($this->zk, zkLog(), 'attlog.dat');
    $this->svc->map(AttendanceDeviceUser::query()->where('device_user_id', '1')->sole(), $this->ali->id);
    expect(fn () => $this->svc->addPunch($this->ali->id, Carbon::parse('2026-03-03 18:00'), ''))->toThrow(DocumentException::class);
    $this->svc->addPunch($this->ali->id, Carbon::parse('2026-03-03 18:00'), 'Forgot to punch out');
    $day = AttendanceDay::query()->where('employee_id', $this->ali->id)->whereDate('work_date', '2026-03-03')->sole();
    expect($day->status)->toBe('present')->and($day->last_out)->toBe('18:00:00')->and($day->overtime_minutes)->toBe(60);

    $wrong = AttendancePunch::query()->where('employee_id', $this->ali->id)->where('punched_at', '2026-03-02 17:45:00')->sole();
    $this->svc->voidPunch($wrong, 'Double badge');
    expect($wrong->fresh()->voided_at)->not->toBeNull()->and(AttendancePunch::query()->whereKey($wrong->id)->exists())->toBeTrue()
        ->and(AttendanceDay::query()->where('employee_id', $this->ali->id)->whereDate('work_date', '2026-03-02')->sole()->status)->toBe('missing_punch');
    expect(fn () => $this->svc->voidPunch($wrong->fresh(), 'again'))->toThrow(DocumentException::class);
});

it('reads a CSV export with a column mapping', function () {
    $path = attFile("Emp No,Date,Time\n7,02/03/2026,08:55\n7,02/03/2026,17:05\n8,31/02/2026,09:00\n", 'csv');
    $log = $this->svc->import($this->csv, $path, 'export.csv');
    expect($log->added)->toBe(2)->and($log->errors)->toHaveCount(1)->and($log->errors[0])->toContain('Line 4');
});

it('rolls daily attendance into the month for payroll', function () {
    AttendanceSummary::query()->create(['employee_id' => $this->ali->id, 'month' => '2026-03-01', 'paid_leaves' => '1']);
    $this->svc->import($this->zk, zkLog(), 'attlog.dat');
    $this->svc->map(AttendanceDeviceUser::query()->where('device_user_id', '1')->sole(), $this->ali->id);
    expect($this->svc->applyToMonth(Carbon::parse('2026-03-01')))->toBe(1);
    $s = AttendanceSummary::query()->where('employee_id', $this->ali->id)->sole();
    expect($s->days_present)->toBe('2.00')->and($s->late_count)->toBe('1.00')->and($s->late_hours)->toBe('0.67')
        ->and($s->overtime_hours)->toBe('0.75')->and($s->paid_leaves)->toBe('1.00');
});

it('imports from the device folder on schedule, once per file, inside storage only', function () {
    $this->zk->update(['import_path' => 'gate']);
    $dir = storage_path('app/attendance/gate');
    @mkdir($dir, 0775, true);
    copy(zkLog(), $dir.'/day1.dat');
    $this->artisan('attendance:import')->assertSuccessful();
    $this->artisan('attendance:import')->assertSuccessful();
    expect($this->zk->imports()->count())->toBe(1)->and($this->zk->imports()->first()->trigger)->toBe('scheduled');
    @unlink($dir.'/day1.dat');

    $this->zk->update(['import_path' => '../../../etc']);
    expect($this->svc->folder($this->zk->fresh()))->toBeNull();
});

it('works on screen with permissions', function () {
    $file = UploadedFile::fake()->createWithContent('attlog.dat', (string) file_get_contents(zkLog()));
    Livewire::test(DevicesScreen::class)->set('deviceId', $this->zk->id)->set('file', $file)->call('importNow')->assertHasNoErrors();
    $u1 = AttendanceDeviceUser::query()->where('device_user_id', '1')->sole();
    Livewire::test(DevicesScreen::class)->set('deviceId', $this->zk->id)->set("mapping.{$u1->id}", $this->ali->id)->call('saveMapping')->assertHasNoErrors();
    expect(AttendanceDay::query()->where('employee_id', $this->ali->id)->count())->toBe(2);
    Livewire::test(DevicesScreen::class)->call('create')->set('device.name', 'Bad')->set('device.import_path', '/etc')->call('saveDevice')->assertHasErrors('device.import_path');
    Livewire::test(DevicesScreen::class)->set('shift.shift_start', '18:00')->call('saveShift')->assertHasErrors('shift.shift_end');

    $day = AttendanceDay::query()->where('employee_id', $this->ali->id)->whereDate('work_date', '2026-03-03')->sole();
    Livewire::test(DaysScreen::class)->set('month', '2026-03')->assertSee('Ali')->call('open', $day->id)->set('punchTime', '17:30')->call('addPunch')->assertHasErrors('reason')
        ->set('reason', 'Forgot')->call('addPunch')->assertHasNoErrors();
    expect($day->fresh()->status)->toBe('present');

    $this->actingAs(userWith(['attendance_devices.view']));
    $this->get(route('payroll.devices'))->assertOk();
    $this->get(route('payroll.attendance-days'))->assertOk();
    Livewire::test(DaysScreen::class)->call('open', $day->id)->set('reason', 'x')->set('punchTime', '10:00')->call('addPunch')->assertForbidden();
    Livewire::test(DaysScreen::class)->call('applyToMonth')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('payroll.devices'))->assertForbidden();
});
