<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A kind of leave (P26): annual, sick, casual, unpaid… Paid leave counts as
 * paid days in attendance, unpaid leave as unpaid days. yearly_days is the
 * entitlement per leave year; unused days carry forward up to carry_forward_max
 * and are paid out in a final settlement when encashable.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_paid
 * @property string $yearly_days
 * @property string|null $carry_forward_max
 * @property bool $encashable
 * @property bool $is_active
 */
class LeaveType extends Model
{
    use LogsActivity;

    protected $guarded = ['id'];

    protected $attributes = ['is_paid' => true, 'encashable' => false, 'is_active' => true, 'yearly_days' => 0];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'encashable' => 'boolean', 'is_active' => 'boolean', 'yearly_days' => 'decimal:2', 'carry_forward_max' => 'decimal:2'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }
}
