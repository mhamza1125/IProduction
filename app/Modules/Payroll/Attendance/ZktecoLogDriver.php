<?php

namespace App\Modules\Payroll\Attendance;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * ZKTeco-compatible attendance log (Y4): the "attlog.dat" / "*_attlog.dat"
 * file the terminals write to a USB stick or that their PC software exports.
 * Each line is tab-separated: user number, "Y-m-d H:i:s", then verify mode,
 * in/out state and work code, which are not needed here. Reading the file
 * keeps the system offline and works with every model; pulling directly
 * over the device's network protocol is left for later (DECISIONS, Y4).
 */
class ZktecoLogDriver implements AttendanceDriver
{
    public function key(): string
    {
        return 'zkteco_log';
    }

    public function label(): string
    {
        return 'ZKTeco attendance log (attlog.dat)';
    }

    public function settings(): array
    {
        return [];
    }

    public function read(string $path, array $settings): iterable
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            yield ['error' => (string) __('The file cannot be read.')];

            return;
        }
        $n = 0;
        while (($line = fgets($handle)) !== false) {
            $n++;
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode("\t", $line));
            if (count($parts) < 2 || $parts[0] === '') {
                yield ['error' => (string) __('Line :n is not an attendance log line.', ['n' => $n])];

                continue;
            }
            try {
                $at = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $parts[1]);
            } catch (Throwable) {
                $at = false;
            }
            if (! $at) {
                yield ['error' => (string) __('Line :n: ":v" is not a date and time.', ['n' => $n, 'v' => $parts[1]])];

                continue;
            }
            yield ['user' => ltrim($parts[0], '0') ?: '0', 'at' => $at];
        }
        fclose($handle);
    }
}
