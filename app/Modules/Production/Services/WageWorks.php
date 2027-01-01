<?php

namespace App\Modules\Production\Services;

use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\PtcStage;
use App\Modules\Production\Models\PtcTransaction;
use App\Modules\Production\Models\WageWork;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\SeparationOfDuties;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Wage work (specification, Module 7 and 11): a Stage Receive by a wage
 * employee records accepted pieces at the route rate. HR or a supervisor
 * reviews it; approval posts Dr Inventory, Cr Wages and Salaries Payable and
 * adds the cost to the PTC. Rejected pieces are unpaid unless approved.
 */
class WageWorks
{
    public function __construct(private readonly ProductionAccounting $accounting, private readonly PtcCosting $costing, private readonly StageRates $rates) {}

    /**
     * $commission: a contractor's commission per piece (null for employees and makers); stored with the rate so later changes never alter past pay.
     * A wage employee with a team head (a contractor) is paid through that contractor: the entry keeps the employee
     * (for the record and the pay sheet) and the contractor it is owed to, with the commission the contractor earns
     * at this stage (the contractor's own Worker Rate commission for the stage, else the stage commission).
     */
    public function record(Employee|Contractor $worker, Ptc $ptc, PtcStage $stage, PtcTransaction $receive, string $good, string $rejected, string $rate, CarbonInterface $date, ?string $commission = null): WageWork
    {
        $paidTo = $worker instanceof Employee ? $this->teamHead($worker) : null;
        if ($paidTo !== null) {
            $commission = $this->rates->resolve(Worker::of($paidTo), $ptc, $stage, $date)['commission'];
        } elseif (! $worker instanceof Contractor || $worker->isMaker()) {
            $commission = null;
        }
        $commission = $commission !== null && Decimal::compare($commission, '0') > 0 ? $commission : null;

        return WageWork::query()->create([
            'employee_id' => $worker instanceof Employee ? $worker->id : null, 'contractor_id' => $worker instanceof Contractor ? $worker->id : null,
            'paid_to_contractor_id' => $paidTo?->id,
            'created_by' => auth()->id(), 'ptc_id' => $ptc->id, 'ptc_stage_id' => $stage->id, 'stage_id' => $stage->stage_id,
            'ptc_transaction_id' => $receive->id, 'work_date' => $date->format('Y-m-d'), 'quantity' => $good, 'rejected_qty' => $rejected,
            'rate' => $rate, 'commission_rate' => $commission, 'amount' => Decimal::mul($good, Decimal::add($rate, $commission ?? '0', 4)), 'status' => 'pending',
        ]);
    }

    /**
     * @param  string  $paidRejected  rejected pieces approved for payment (needs wage_work.override)
     */
    public function approve(WageWork $work, string $paidRejected = '0'): WageWork
    {
        return DB::transaction(function () use ($work, $paidRejected) {
            $work = WageWork::query()->with(['employee', 'contractor', 'paidTo', 'ptc', 'stage'])->lockForUpdate()->findOrFail($work->id);
            if ($work->status !== 'pending') {
                throw new DocumentException('This wage work was already reviewed.');
            }
            SeparationOfDuties::assertNotCreator($work->created_by, 'this piece work entry');
            if (Decimal::compare($paidRejected, '0') > 0) {
                if (! auth()->user()?->can('wage_work.override')) {
                    throw new DocumentException('Paying for rejected pieces needs permission.');
                }
                if (Decimal::compare($paidRejected, $work->rejected_qty) > 0) {
                    throw new DocumentException("Only {$work->rejected_qty} pieces were rejected.");
                }
            }

            $pieces = Decimal::add($work->quantity, $paidRejected, 4);
            // A contractor is owed labour plus commission in one amount; the PTC records the two apart.
            $commission = $work->commission_rate === null ? '0' : Decimal::mul($pieces, (string) $work->commission_rate);
            $amount = Decimal::add(Decimal::mul($pieces, $work->rate), $commission);
            $worker = $work->worker();
            // Owed to the team head when the employee works under a contractor, else to the worker.
            $payee = $work->paidTo ?? $worker;
            $who = $work->paidTo ? $work->paidTo->name.' ('.$worker->name.')' : $worker->name;
            $journal = $this->accounting->labor($payee, $amount, $work->work_date, $work,
                ($payee instanceof Contractor ? 'Contractor work ' : 'Wage work ').$who.($work->ptc ? " {$work->ptc->number}" : '').($work->stage ? " {$work->stage->name}" : ''), onStock: $work->ptc !== null);

            $work->update(['status' => 'approved', 'paid_rejected_qty' => $paidRejected, 'amount' => $amount, 'approved_by' => auth()->id(), 'approved_at' => now(), 'journal_id' => $journal?->id]);

            if ($work->ptc) {
                $labour = Decimal::sub($amount, $commission);
                $this->costing->add($work->ptc, $payee instanceof Contractor ? 'contractor' : 'wage', $labour, $work, $who);
                if (Decimal::compare($commission, '0') > 0) {
                    $this->costing->add($work->ptc, 'commission', $commission, $work, $payee->name);
                }
                if ($work->ptc->isFinished()) {
                    // Arrived after the PTC finished: goes straight onto the output lot.
                    app(PtcTransactions::class)->settleLateCost($work->ptc);
                }
            }

            return $work;
        });
    }

    /** Work entered by hand (no PTC): pending until reviewed. */
    public function recordManual(Employee $employee, CarbonInterface $date, string $description, string $quantity, string $rate): WageWork
    {
        if ($employee->employee_type !== Employee::TYPE_WAGE) {
            throw new DocumentException("{$employee->name} is not a wage employee.");
        }
        if (trim($description) === '' || Decimal::compare($quantity, '0') <= 0 || Decimal::isNegative($rate)) {
            throw new DocumentException('Describe the work and enter a quantity above zero and a rate.');
        }

        return WageWork::query()->create([
            'employee_id' => $employee->id, 'paid_to_contractor_id' => $this->teamHead($employee)?->id,
            'created_by' => auth()->id(), 'work_date' => $date->format('Y-m-d'), 'description' => $description,
            'quantity' => $quantity, 'rate' => $rate, 'amount' => Decimal::mul($quantity, $rate), 'status' => 'pending',
        ]);
    }

    /**
     * Approved work not yet paid, up to the end of a month (payroll).
     *
     * @return Collection<int, WageWork>
     */
    public function unpaidFor(Employee $employee, CarbonInterface $until): Collection
    {
        // Work paid through a team head is owed to the contractor, never paid again by payroll.
        return WageWork::query()->with(['ptc', 'stage'])->where('employee_id', $employee->id)->where('status', 'approved')
            ->whereNull('paid_to_contractor_id')->whereNull('payroll_line_id')->whereDate('work_date', '<=', $until)->orderBy('work_date')->get();
    }

    /**
     * Marks work as paid by a payroll line; refuses work already paid.
     *
     * @param  list<int>  $ids
     */
    public function markPaid(array $ids, int $payrollLineId): void
    {
        $rows = WageWork::query()->whereIn('id', $ids)->lockForUpdate()->get();
        foreach ($rows as $w) {
            if ($w->payroll_line_id !== null || $w->status !== 'approved') {
                throw new DocumentException('A wage work record on this payroll is already paid or no longer approved.');
            }
        }
        WageWork::query()->whereIn('id', $ids)->update(['payroll_line_id' => $payrollLineId]);
    }

    /** The active contractor a wage employee works under, if any. */
    private function teamHead(Employee $employee): ?Contractor
    {
        if ($employee->team_contractor_id === null || $employee->employee_type !== Employee::TYPE_WAGE) {
            return null;
        }
        $head = Contractor::query()->find($employee->team_contractor_id);

        return $head !== null && $head->is_active && ! $head->isMaker() ? $head : null;
    }

    public function reject(WageWork $work, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }
        DB::transaction(function () use ($work, $reason) {
            $work = WageWork::query()->lockForUpdate()->findOrFail($work->id);
            if ($work->status !== 'pending') {
                throw new DocumentException('This wage work was already reviewed.');
            }
            $work->update(['status' => 'rejected', 'notes' => $reason, 'approved_by' => auth()->id(), 'approved_at' => now()]);
        });
    }
}
