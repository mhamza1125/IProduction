<?php

namespace App\Modules\Payroll\Attendance;

use Carbon\CarbonImmutable;

/**
 * Reads punches from a device export (Y4). Drivers are pluggable: register
 * them with AttendanceDevices::driver().
 */
interface AttendanceDriver
{
    public function key(): string;

    public function label(): string;

    /**
     * Settings the device screen asks for: key => label.
     *
     * @return array<string, string>
     */
    public function settings(): array;

    /**
     * The punches in a file. Each row is the device user number and the time,
     * or an error message for a row that cannot be read.
     *
     * @param  array<string, mixed>  $settings
     * @return iterable<int, array{user: string, at: CarbonImmutable}|array{error: string}>
     */
    public function read(string $path, array $settings): iterable;
}
