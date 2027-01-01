<?php

namespace App\Modules\People\Models;

use App\Modules\Core\Models\Lookup;
use App\Modules\People\Concerns\IsPartyProfile;
use App\Modules\People\Database\Factories\EmployeeFactory;
use App\Support\Models\Attachable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An in-house worker. Salary employees get a fixed monthly salary, daily-wage
 * employees a daily rate for the days they are present, and wage employees
 * are paid for recorded (piece) work. Never merged with contractors.
 * monthly_salary and daily_rate hold the rate in force today; the history with
 * effective dates is in salary_revisions (SalaryHistory, P23).
 *
 * @property int $id
 * @property int|null $dimension1_id default analytic dimension values (P11)
 * @property int|null $dimension2_id
 * @property string|null $father_name
 * @property array<string, string>|null $tax_ids tax and identity numbers, keyed by the country pack's fields
 * @property string|null $phone
 * @property string|null $address
 * @property int|null $department_id
 * @property int|null $designation_id
 * @property int|null $team_contractor_id
 * @property string $employee_type
 * @property Carbon $join_date
 * @property Carbon|null $exit_date
 * @property string|null $monthly_salary
 * @property string|null $daily_rate
 * @property int|null $payment_method_id
 * @property string|null $bank_name
 * @property string|null $bank_branch
 * @property string|null $bank_account_title
 * @property string|null $bank_account_number
 * @property string|null $iban
 */
#[UseFactory(EmployeeFactory::class)]
class Employee extends Model implements Attachable
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, IsPartyProfile;

    public const TYPE_SALARY = 'salary';

    public const TYPE_WAGE = 'wage';

    public const TYPE_DAILY = 'daily';

    public const TYPES = [self::TYPE_SALARY => 'Salary', self::TYPE_DAILY => 'Daily wage', self::TYPE_WAGE => 'Wage (piece rate)'];

    protected $fillable = [
        'dimension1_id', 'dimension2_id',
        'party_id', 'code', 'name', 'father_name', 'tax_ids', 'phone', 'address', 'department_id',
        'designation_id', 'employee_type', 'team_contractor_id', 'join_date', 'exit_date', 'monthly_salary', 'daily_rate',
        'payment_method_id', 'bank_name', 'bank_branch', 'bank_account_title', 'bank_account_number', 'iban', 'is_active',
    ];

    protected function casts(): array
    {
        return ['tax_ids' => 'array',
            'is_active' => 'boolean',
            'join_date' => 'date',
            'exit_date' => 'date',
            'monthly_salary' => 'decimal:2',
            'daily_rate' => 'decimal:2',
        ];
    }

    public static function codeType(): string
    {
        return 'employee';
    }

    public function permissionKey(): string
    {
        return 'employees';
    }

    /**
     * Fields hidden from the activity history of users without the permission.
     *
     * @return array<string, string>
     */
    public function sensitiveAttributes(): array
    {
        return ['monthly_salary' => 'salary.view', 'daily_rate' => 'salary.view'];
    }

    /** The contractor this wage employee works under: their piece work is paid to that contractor. */
    /** @return BelongsTo<Contractor, $this> */
    public function teamContractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class, 'team_contractor_id');
    }

    /** @return HasMany<SalaryRevision, $this> */
    public function salaryRevisions(): HasMany
    {
        return $this->hasMany(SalaryRevision::class);
    }

    /** @return BelongsTo<Lookup, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'department_id')->withTrashed();
    }

    /** @return BelongsTo<Lookup, $this> */
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'designation_id')->withTrashed();
    }

    /** @return BelongsTo<Lookup, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'payment_method_id')->withTrashed();
    }
}
