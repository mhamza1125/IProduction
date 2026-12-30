<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A pay component given to an employee from a date (to a date, or open). A value here
 * overrides the component's own amount or percentage.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $pay_component_id
 * @property string|null $value
 * @property Carbon $effective_from
 * @property Carbon|null $effective_to
 */
class EmployeePayComponent extends Model
{
    use LogsActivity;

    protected $fillable = ['employee_id', 'pay_component_id', 'value', 'effective_from', 'effective_to'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'effective_from' => 'date', 'effective_to' => 'date'];
    }

    /** @return BelongsTo<PayComponent, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class, 'pay_component_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pay_components')->logFillable()->logOnlyDirty();
    }
}
