<?php

namespace App\Modules\Payroll\Attendance;

use App\Support\Imports\RowsImport;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * CSV or Excel export with a heading row and a saved column mapping (Y4):
 * the user number column, and either one date-time column or separate date
 * and time columns, read with the chosen format.
 */
class SpreadsheetDriver implements AttendanceDriver
{
    public function key(): string
    {
        return 'spreadsheet';
    }

    public function label(): string
    {
        return 'CSV or Excel file (column mapping)';
    }

    public function settings(): array
    {
        return ['user_column' => 'Column with the user number', 'datetime_column' => 'Column with date and time (or leave empty)',
            'date_column' => 'Column with the date', 'time_column' => 'Column with the time', 'format' => 'Date format, e.g. Y-m-d H:i:s or d/m/Y H:i'];
    }

    public function read(string $path, array $settings): iterable
    {
        $import = new RowsImport;
        try {
            Excel::import($import, $path);
        } catch (Throwable) {
            yield ['error' => (string) __('The file cannot be read as CSV or Excel.')];

            return;
        }
        $key = fn (?string $c) => str((string) $c)->trim()->snake()->toString();
        $user = $key($settings['user_column'] ?? 'user_id');
        $datetime = $key($settings['datetime_column'] ?? '');
        $date = $key($settings['date_column'] ?? '');
        $time = $key($settings['time_column'] ?? '');
        $format = trim((string) ($settings['format'] ?? '')) ?: 'Y-m-d H:i:s';
        foreach ($import->rows as $i => $row) {
            $line = $i + 2;
            $who = trim((string) ($row[$user] ?? ''));
            $raw = $datetime !== '' ? ($row[$datetime] ?? null) : trim(($row[$date] ?? '').' '.($row[$time] ?? ''));
            if ($who === '' || $raw === null || trim((string) $raw) === '') {
                yield ['error' => (string) __('Line :n: the user number or time is missing.', ['n' => $line])];

                continue;
            }
            try {
                $at = is_numeric($raw) ? CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $raw)) : CarbonImmutable::createFromFormat($format, trim((string) $raw));
                // Strict: 31/02 must not roll over into March.
                if ($at && ! is_numeric($raw) && $at->format($format) !== trim((string) $raw)) {
                    $at = false;
                }
            } catch (Throwable) {
                $at = false;
            }
            if (! $at) {
                yield ['error' => (string) __('Line :n: ":v" is not a time in the format :f.', ['n' => $line, 'v' => (string) $raw, 'f' => $format])];

                continue;
            }
            yield ['user' => $who, 'at' => $at];
        }
    }
}
