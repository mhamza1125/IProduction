<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Payroll\Livewire\Statutory\Index as StatutoryScreen;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\Payroll\Services\ProvidentFund;
use App\Modules\Payroll\Services\Settlements;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->pf = app(ProvidentFund::class);
    app(Settings::class)->setMany(['payroll.pf_enabled' => true, 'payroll.pf_employee_rate' => '10', 'payroll.pf_employer_rate' => '10', 'payroll.pf_vesting' => '0:0, 2:50, 5:100']);
    $this->zara = Employee::factory()->create(['name' => 'Zara', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '50000', 'join_date' => '2023-01-01']);
    app(SalaryHistory::class)->add($this->zara, SalaryRevision::MONTHLY, '50000', Carbon::parse('2023-01-01'));
    $this->pf->setMembers([$this->zara->id => 'PF-007'], Carbon::parse('2026-01-01'));
});

function pfPost(string $month): void
{
    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve(app(Payrolls::class)->create(Carbon::parse($month))));
}

function pfBalance(string $key, ?int $employeeId = null): string
{
    return (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', $key)
        ->when($employeeId, fn ($q) => $q->where('l.ledgerable_id', $employeeId))->selectRaw('coalesce(sum(l.credit) - sum(l.debit), 0) as b')->value('b');
}

it('deducts the member share and posts both shares to the fund', function () {
    pfPost('2026-01-01');
    $line = PayrollLine::query()->sole();
    expect($line->pf_employee)->toBe('5000.00')->and($line->pf_employer)->toBe('5000.00')->and($line->net_payable)->toBe('45000.00')
        ->and($line->items()->where('kind', 'provident_fund')->value('amount'))->toBe('-5000.00');
    expect(pfBalance('provident_fund', $this->zara->id))->toBe('10000.00')
        ->and((string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'employer_pf')->sum('l.debit'))->toBe('5000.00');

    pfPost('2026-02-01');
    expect($this->pf->balance($this->zara))->toBe(['employee' => '10000.00', 'employer' => '10000.00'])
        ->and($this->pf->statement($this->zara)->last()['total'])->toBe('20000.00');

    // Not a member, or switched off: nothing deducted.
    app(Settings::class)->set('payroll.pf_enabled', false);
    $run = app(Payrolls::class)->create(Carbon::parse('2026-03-01'));
    expect($run->lines()->sole()->pf_employee)->toBe('0.00');
});

it('uses gross pay as the base when chosen', function () {
    app(Settings::class)->set('payroll.pf_basis', 'gross');
    $run = app(Payrolls::class)->create(Carbon::parse('2026-01-01'));
    app(Payrolls::class)->editLine($run->lines()->sole(), '10000');
    expect($run->lines()->sole()->pf_employee)->toBe('6000.00'); // 10% of 60,000
});

it('pays out own share and the vested employer share on leaving, forfeiting the rest', function () {
    pfPost('2026-01-01');
    pfPost('2026-02-01');
    // Joined 2023-01-01, leaves 2026-03-31: 3.24 years → 50% of the employer share vests.
    $s = app(Settlements::class)->save(null, ['employee_id' => $this->zara->id, 'exit_date' => '2026-03-31', 'exit_reason' => 'resignation']);
    $kinds = collect($s->lines)->keyBy('kind');
    expect($kinds['pf_employee']['amount'])->toBe('10000.00')->and($kinds['pf_employer']['amount'])->toBe('5000.00')->and($kinds['pf_employer']['forfeit'])->toBe('5000.00');

    app(Settlements::class)->post(approver(DocumentWorkflow::class)->approve($s));
    expect(pfBalance('provident_fund', $this->zara->id))->toBe('0.00') // paid out or forfeited
        ->and(DB::table('pf_members')->where('employee_id', $this->zara->id)->value('left_on'))->toBe('2026-03-31');
    $employerNet = (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'employer_pf')->selectRaw('sum(l.debit) - sum(l.credit) as b')->value('b');
    expect($employerNet)->toBe('5000.00'); // 10,000 contributed − 5,000 forfeited
});

it('limits a loan against the fund to a share of the vested balance', function () {
    pfPost('2026-01-01');
    pfPost('2026-02-01');
    $moves = app(MoneyMovements::class);
    $moves->postVoucher(approver(DocumentWorkflow::class)->approve($moves->saveVoucher(null, ['voucher_date' => '2026-01-01', 'description' => 'Float'], [
        ['account' => 'money:'.MoneyAccount::cashBook()->id, 'debit' => '100000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100000']])));
    // Vested: 10,000 own + 50% of 10,000 = 15,000; 80% = 12,000.
    expect($this->pf->loanLimit($this->zara, '3.2'))->toBe('12000.00');
    $data = ['employee_id' => $this->zara->id, 'loan_date' => '2026-03-01', 'money_account_id' => MoneyAccount::cashBook()->id, 'installment' => '1000', 'start_month' => '2026-04-01', 'is_pf_loan' => true];
    expect(fn () => app(LoansAndAdvances::class)->saveLoan(null, ['amount' => '12500'] + $data))->toThrow(DocumentException::class, 'at most 12000.00');
    $loan = app(LoansAndAdvances::class)->saveLoan(null, ['amount' => '12000'] + $data);
    expect($loan->is_pf_loan)->toBeTrue()->and($this->pf->loanLimit($this->zara, '3.2'))->toBe('0.00');
});

it('manages the provident fund settings and members, and shows the statement', function () {
    Livewire::test(StatutoryScreen::class)->set('pf_vesting', '3:fifty')->call('savePf')->assertHasErrors('pf_vesting');
    Livewire::test(StatutoryScreen::class)->set('pf_employee_rate', '5')->set('pf_vesting', '0:100')->call('savePf')->assertHasNoErrors();
    expect(app(Settings::class)->get('payroll.pf_employee_rate'))->toBe('5');

    $other = Employee::factory()->create();
    Livewire::test(StatutoryScreen::class)->call('editPfMembers')->set("members.{$other->id}.on", true)->set("members.{$other->id}.reg", 'PF-008')->call('savePfMembers')->assertHasNoErrors();
    expect(DB::table('pf_members')->whereNull('left_on')->pluck('member_no')->sort()->values()->all())->toBe(['PF-007', 'PF-008']);

    pfPost('2026-01-01');
    $this->get(route('reports.show', ['key' => 'pf-statement']))->assertOk()->assertSee('Zara')->assertSee('PF-007');
});
