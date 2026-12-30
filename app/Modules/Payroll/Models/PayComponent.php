<?php

namespace App\Modules\Payroll\Models;

use App\Support\Models\GuardsUsage;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An allowance (earning) or deduction type: a fixed amount or a percentage of the monthly
 * salary, taxable or not. Assigned to employees with effective dates (EmployeePayComponent).
 *
 * @property int $id
 * @property string $name
 * @property string $kind earning | deduction
 * @property string $calc fixed | percent
 * @property string $value
 * @property bool $taxable
 * @property bool $is_active
 */
class PayComponent extends Model
{
    use GuardsUsage, LogsActivity;

    public const KINDS = ['earning' => 'Allowance (earning)', 'deduction' => 'Deduction'];

    public const CALCS = ['fixed' => 'Fixed amount', 'percent' => '% of monthly salary'];

    protected $fillable = ['name', 'kind', 'calc', 'value', 'taxable', 'is_active'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'taxable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pay_components')->logFillable()->logOnlyDirty();
    }
}
