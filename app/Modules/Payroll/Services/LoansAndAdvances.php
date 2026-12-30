<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Payroll\Models\EmployeeLoan;
use App\Modules\Payroll\Models\LoanInstallmentChange;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\SalaryAdvance;
use App\Modules\People\Models\Employee;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Employee loans and salary advances (specification, Module 11).
 *   Loan issued:     Dr Employee Loans, Cr cash/bank
 *   Salary advance:  Dr Employee Advances, Cr cash/bank
 * Payroll recovers them (installments and advances deducted).
 */
class LoansAndAdvances
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly DocumentWorkflow $workflow,
        private readonly JournalPoster $journals,
        private readonly MoneyAccounts $accounts,
    ) {}

    /** @param  array<string, mixed>  $data  employee_id, loan_date, amount, money_account_id, installment, start_month, notes */
    public function saveLoan(?EmployeeLoan $loan, array $data): EmployeeLoan
    {
        if ($loan && ! $loan->isDraft()) {
            throw new DocumentException("{$loan->number} is {$loan->status} and cannot be edited.");
        }
        $this->assertPkrAccount((int) $data['money_account_id']);
        $amount = Decimal::round((string) $data['amount']);
        $installment = Decimal::round((string) $data['installment']);
        if (Decimal::compare($amount, '0') <= 0 || Decimal::compare($installment, '0') <= 0) {
            throw new DocumentException('The amount and installment must be above zero.');
        }
        if (Decimal::compare($installment, $amount) > 0) {
            throw new DocumentException('The installment cannot be more than the loan.');
        }
        $this->assertActiveEmployee((int) $data['employee_id']);
        // A loan against the provident fund is limited to a share of the member's vested balance (X1).
        $isPf = (bool) ($data['is_pf_loan'] ?? false);
        if ($isPf) {
            $employee = Employee::query()->findOrFail($data['employee_id']);
            $years = (string) BigDecimal::of((int) $employee->join_date->diffInDays(Carbon::parse($data['loan_date'])) + 1)->dividedBy('365.25', 4, RoundingMode::Down);
            $limit = app(ProvidentFund::class)->loanLimit($employee, $years);
            if (Decimal::compare($amount, $limit) > 0) {
                throw new DocumentException("{$employee->name} can borrow at most {$limit} against the provident fund.");
            }
        }

        return Atomic::save(function () use ($loan, $data, $amount, $installment, $isPf) {
            $loan ??= new EmployeeLoan(['number' => $this->numbers->next('employee_loan', Carbon::parse($data['loan_date'])), 'created_by' => auth()->id()]);
            $loan->fill(['employee_id' => $data['employee_id'], 'loan_date' => $data['loan_date'], 'amount' => $amount, 'money_account_id' => $data['money_account_id'],
                'installment' => $installment, 'is_pf_loan' => $isPf, 'start_month' => Carbon::parse($data['start_month'])->startOfMonth()->format('Y-m-d'), 'notes' => $data['notes'] ?? null ?: null])->save();

            return $loan;
        }, retry: $loan === null);
    }

    public function postLoan(EmployeeLoan $loan, ?string $overrideReason = null): EmployeeLoan
    {
        return $this->workflow->post($loan, function (EmployeeLoan $l) {
            $money = $l->moneyAccount()->firstOrFail();
            $this->accounts->assertCanPay($money, $l->amount, $l->loan_date);
            $this->journals->post((new JournalEntry($l->loan_date, base_currency(), "{$l->number} loan to {$l->employee->name}", $l))
                ->debit('employee_loans', $l->amount, $l->employee)->credit($money, $l->amount));
        }, $overrideReason);
    }

    /**
     * Posts a loan or advance carried over from the old system (go-live):
     * against Opening Balance instead of a cash/bank account.
     */
    public function postOpening(EmployeeLoan|SalaryAdvance $doc, string $description, Model&Document $partOf): EmployeeLoan|SalaryAdvance
    {
        $doc = $this->workflow->approveAsPartOf($doc, $partOf);

        return $this->workflow->post($doc, function (EmployeeLoan|SalaryAdvance $d) use ($description) {
            $account = $d instanceof EmployeeLoan ? 'employee_loans' : 'employee_advances';
            $date = $d instanceof EmployeeLoan ? $d->loan_date : $d->advance_date;
            $this->journals->post((new JournalEntry($date, base_currency(), "{$d->number} {$description}", $d))
                ->debit($account, $d->amount, $d->employee)->credit('opening_balance', $d->amount));
        });
    }

    /** Reduce, skip (0) or increase one month's installment, with a reason. */
    public function changeInstallment(EmployeeLoan $loan, CarbonInterface $month, string $amount, string $reason): LoanInstallmentChange
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }
        if (! $loan->isPosted()) {
            throw new DocumentException('Only posted loans have installments.');
        }
        if (Decimal::isNegative($amount)) {
            throw new DocumentException('The installment cannot be negative.');
        }
        $month = $month->copy()->startOfMonth();
        if (PayrollLine::query()->where('employee_id', $loan->employee_id)->whereDate('month', $month)->whereNotNull('posted_key')->exists()) {
            throw new DocumentException('Payroll for '.$month->format('M Y').' is already posted.');
        }
        $change = LoanInstallmentChange::query()->updateOrCreate(['employee_loan_id' => $loan->id, 'month' => $month->format('Y-m-d')],
            ['amount' => Decimal::round($amount), 'reason' => $reason, 'created_by' => auth()->id()]);
        activity('documents')->performedOn($loan)->event('installment_changed')->withProperties(['month' => $month->format('Y-m'), 'amount' => $amount, 'reason' => $reason])->log('Installment changed');

        return $change;
    }

    /** @param  array<string, mixed>  $data  employee_id, advance_date, amount, salary_month, money_account_id, notes */
    public function saveAdvance(?SalaryAdvance $advance, array $data): SalaryAdvance
    {
        if ($advance && ! $advance->isDraft()) {
            throw new DocumentException("{$advance->number} is {$advance->status} and cannot be edited.");
        }
        $this->assertPkrAccount((int) $data['money_account_id']);
        $amount = Decimal::round((string) $data['amount']);
        if (Decimal::compare($amount, '0') <= 0) {
            throw new DocumentException('The amount must be above zero.');
        }
        $this->assertActiveEmployee((int) $data['employee_id']);

        return Atomic::save(function () use ($advance, $data, $amount) {
            $advance ??= new SalaryAdvance(['number' => $this->numbers->next('salary_advance', Carbon::parse($data['advance_date'])), 'created_by' => auth()->id()]);
            $advance->fill(['employee_id' => $data['employee_id'], 'advance_date' => $data['advance_date'], 'amount' => $amount, 'money_account_id' => $data['money_account_id'],
                'salary_month' => Carbon::parse($data['salary_month'])->startOfMonth()->format('Y-m-d'), 'notes' => $data['notes'] ?? null ?: null])->save();

            return $advance;
        }, retry: $advance === null);
    }

    public function postAdvance(SalaryAdvance $advance, ?string $overrideReason = null): SalaryAdvance
    {
        return $this->workflow->post($advance, function (SalaryAdvance $a) {
            $money = $a->moneyAccount()->firstOrFail();
            $this->accounts->assertCanPay($money, $a->amount, $a->advance_date);
            $this->journals->post((new JournalEntry($a->advance_date, base_currency(), "{$a->number} salary advance to {$a->employee->name} for ".$a->salary_month->format('M Y'), $a))
                ->debit('employee_advances', $a->amount, $a->employee)->credit($money, $a->amount));
        }, $overrideReason);
    }

    private function assertPkrAccount(int $id): void
    {
        $account = MoneyAccount::query()->findOrFail($id);
        if ($account->currency_code !== base_currency() || ! $account->is_active) {
            throw new DocumentException('Pay from an active '.base_currency().' cash or bank account.');
        }
    }

    private function assertActiveEmployee(int $id): void
    {
        if (! Employee::query()->whereKey($id)->value('is_active')) {
            throw new DocumentException('Choose an active employee.');
        }
    }
}
