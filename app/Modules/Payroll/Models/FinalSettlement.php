<?php

namespace App\Modules\Payroll\Models;

use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\HasDocumentWorkflow;
use App\Support\Finance\Payable;
use App\Support\Models\Attachable;
use App\Support\Models\HasAttachmentsAndNotes;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * What an employee is paid (or owes) when they leave (P26): pay for the last
 * days not yet in a payroll, leave encashment, gratuity, other additions, less
 * loans and advances still outstanding and other recoveries. Posted through
 * the document workflow; the net is paid with a normal payment (Payable).
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $exit_date
 * @property string $exit_reason
 * @property string $last_salary
 * @property string $service_years
 * @property list<array{kind: string, description: string, amount: string, source_type?: string|null, source_id?: int|null, forfeit?: string}> $lines
 * @property string $total_pay
 * @property string $total_recover
 * @property string $net_payable
 * @property string $paid_amount
 * @property string|null $notes
 * @property-read Employee $employee
 */
class FinalSettlement extends Model implements Attachable, Document, Payable
{
    use HasAttachmentsAndNotes, HasDocumentWorkflow, LogsActivity;

    public const REASONS = ['resignation' => 'Resignation', 'termination' => 'Termination', 'retirement' => 'Retirement', 'contract_end' => 'End of contract', 'death' => 'Death'];

    public const KINDS = [
        'final_pay' => 'Pay for the last days', 'leave_encashment' => 'Leave encashment', 'gratuity' => 'Gratuity', 'addition' => 'Other addition',
        'pf_employee' => 'Provident fund (own share)', 'pf_employer' => 'Provident fund (employer share)',
        'loan' => 'Loan outstanding', 'advance' => 'Advance outstanding', 'notice' => 'Notice period shortfall', 'deduction' => 'Other deduction',
    ];

    protected $fillable = ['number', 'employee_id', 'exit_date', 'exit_reason', 'last_salary', 'service_years', 'lines', 'total_pay', 'total_recover', 'net_payable', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['exit_date' => 'date', 'lines' => 'array', 'last_salary' => 'decimal:2', 'service_years' => 'decimal:4', 'total_pay' => 'decimal:2', 'total_recover' => 'decimal:2',
            'net_payable' => 'decimal:2', 'paid_amount' => 'decimal:2', 'approved_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return list<string> */
    public function mutableWhenLocked(): array
    {
        return ['paid_amount'];
    }

    public function documentType(): string
    {
        return 'final_settlement';
    }

    public function documentDate(): CarbonInterface
    {
        return $this->exit_date;
    }

    public function permissionKey(): string
    {
        return 'final_settlements';
    }

    public function showUrl(): string
    {
        return route('payroll.settlements.show', $this);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function payableBalance(): string
    {
        if (! $this->isPosted() || Decimal::compare($this->net_payable, '0') <= 0) {
            return '0.00';
        }

        return Decimal::sub($this->net_payable, $this->paid_amount);
    }

    public function applyPayment(string $amount): void
    {
        $this->forceFill(['paid_amount' => Decimal::add($this->paid_amount, $amount)])->save();
    }

    public function payableBy(Model $payee): bool
    {
        return $payee instanceof Employee && $payee->id === $this->employee_id;
    }

    public function payableLabel(): string
    {
        return "Final settlement {$this->number}";
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'exit_date', 'net_payable', 'paid_amount'])->logOnlyDirty()->useLogName('documents');
    }
}
