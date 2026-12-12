<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A salary transfer file layout for a bank (X2). Data only: each column is a
 * field from a fixed list (or a fixed text), with its header; the date and
 * amount formats and the delimiter are settings.
 *
 * @property int $id
 * @property string $name
 * @property string|null $bank_match
 * @property string $format csv | xlsx
 * @property string $delimiter
 * @property bool $include_header
 * @property string $date_format
 * @property int $amount_decimals
 * @property string $decimal_mark
 * @property string|null $narration
 * @property list<array{field: string, header: string, value?: string|null}> $columns
 * @property bool $is_active
 */
class BankFileTemplate extends Model
{
    use LogsActivity;

    /** Fields a column can show. */
    public const FIELDS = [
        'employee_code' => 'Employee code', 'employee_name' => 'Employee name', 'account_title' => 'Account title', 'account_number' => 'Account number',
        'iban' => 'IBAN', 'account_or_iban' => 'IBAN, else account number', 'bank_name' => 'Bank', 'bank_branch' => 'Branch', 'tax_id' => 'CNIC / tax ID',
        'amount' => 'Amount', 'payment_date' => 'Payment date', 'month' => 'Salary month', 'run_number' => 'Payroll number',
        'debit_account' => 'Company account (debited)', 'narration' => 'Narration', 'serial' => 'Serial no.', 'fixed' => 'Fixed text',
    ];

    public const DATE_FORMATS = ['d/m/Y' => '31/12/2026', 'd-m-Y' => '31-12-2026', 'Y-m-d' => '2026-12-31', 'dmY' => '31122026', 'Ymd' => '20261231', 'm/d/Y' => '12/31/2026'];

    public const DELIMITERS = [',' => 'Comma', ';' => 'Semicolon', '|' => 'Pipe', 'tab' => 'Tab'];

    protected $guarded = ['id'];

    protected $attributes = ['format' => 'csv', 'delimiter' => ',', 'include_header' => true, 'date_format' => 'd/m/Y', 'amount_decimals' => 2, 'decimal_mark' => '.', 'is_active' => true];

    protected function casts(): array
    {
        return ['columns' => 'array', 'include_header' => 'boolean', 'is_active' => 'boolean', 'amount_decimals' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
