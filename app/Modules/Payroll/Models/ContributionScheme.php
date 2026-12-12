<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A statutory contribution (P24), e.g. EOBI or provincial social security:
 * employee and employer rates (%) of a base. The base is a fixed amount (e.g.
 * the minimum wage) or the month's gross pay, capped at base_amount when set.
 * Only employees assigned to the scheme contribute; max_wage limits it to
 * employees earning up to that amount.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $employee_rate
 * @property string $employer_rate
 * @property string $base_type fixed | gross
 * @property string|null $base_amount
 * @property string|null $max_wage
 * @property bool $is_active
 */
class ContributionScheme extends Model
{
    use LogsActivity;

    public const BASE_TYPES = ['fixed' => 'Fixed amount (e.g. minimum wage)', 'gross' => 'Gross pay (capped at the base amount if set)'];

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'base_type' => 'fixed'];

    protected function casts(): array
    {
        return ['employee_rate' => 'decimal:4', 'employer_rate' => 'decimal:4', 'base_amount' => 'decimal:2', 'max_wage' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('payroll');
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_contribution_schemes')->withPivot('registration_no')->withTimestamps();
    }
}
