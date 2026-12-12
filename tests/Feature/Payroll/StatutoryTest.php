<?php

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Payroll\Livewire\Statutory\Index as StatutoryScreen;
use App\Modules\Payroll\Models\ContributionScheme;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollTaxTable;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\Payroll\Services\Statutory;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->statutory = app(Statutory::class);
    $this->statutory->loadCountryDefaults();
    app(Settings::class)->setMany(['payroll.income_tax' => true, 'payroll.contributions' => true]);
    $this->nadia = Employee::factory()->create(['name' => 'Nadia', 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '150000', 'join_date' => '2025-01-01']);
    app(SalaryHistory::class)->add($this->nadia, SalaryRevision::MONTHLY, '150000', Carbon::parse('2025-01-01'));
});

function statLine(string $month, Employee $e, bool $post = false): PayrollLine
{
    $run = app(Payrolls::class)->create(Carbon::parse($month));
    if ($post) {
        $run = app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));
    }

    return $run->lines()->where('employee_id', $e->id)->sole();
}

it('works out annual tax by slab, with surcharge above the threshold', function () {
    $table = PayrollTaxTable::query()->sole();
    expect($this->statutory->annualTax('600000', $table))->toBe('0.00')
        ->and($this->statutory->annualTax('1050000', $table))->toBe('4500.00')
        ->and($this->statutory->annualTax('1800000', $table))->toBe('72000.00')
        ->and($this->statutory->annualTax('2300000', $table))->toBe('139000.00')
        // 616,000 + 35% of 7,900,000 = 3,381,000, + 9% surcharge = 3,685,290.
        ->and($this->statutory->annualTax('12000000', $table))->toBe('3685290.00');
});

it('withholds income tax monthly by projecting the tax year, and follows a pay rise', function () {
    // July (12 months left): 1,800,000 projected → 72,000 a year → 6,000.
    $july = statLine('2026-07-01', $this->nadia, post: true);
    expect($july->taxable_income)->toBe('150000.00')->and($july->income_tax)->toBe('6000.00')
        ->and($july->items()->where('kind', 'income_tax')->value('amount'))->toBe('-6000.00');
    expect(statLine('2026-08-01', $this->nadia, post: true)->income_tax)->toBe('6000.00');

    // A rise to 200,000 from September: 300,000 + 200,000 + 200,000 × 9 = 2,300,000 → 139,000 a year,
    // less 12,000 already withheld, over the 10 months left = 12,700.
    app(SalaryHistory::class)->add($this->nadia, SalaryRevision::MONTHLY, '200000', Carbon::parse('2026-09-01'));
    $sept = statLine('2026-09-01', $this->nadia);
    expect($sept->income_tax)->toBe('12700.00')->and($sept->statutory['income_tax']['months_left'])->toBe(10);
});

it('deducts EOBI from the employee and posts both shares with the tax', function () {
    $eobi = ContributionScheme::query()->where('code', 'EOBI')->sole();
    $this->statutory->setMembers($eobi, [$this->nadia->id => 'EOBI-123']);

    $line = statLine('2026-07-01', $this->nadia, post: true);
    // EOBI on the 37,000 base: employee 1% = 370, employer 5% = 1,850.
    expect($line->employee_contributions)->toBe('370.00')->and($line->employer_contributions)->toBe('1850.00')
        ->and($line->net_payable)->toBe('143630.00') // 150,000 − 6,000 tax − 370
        ->and($line->statutory['contributions'][0]['registration_no'])->toBe('EOBI-123');

    $credit = fn (string $key) => (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', $key)->sum('l.credit');
    $debit = fn (string $key) => (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', $key)->sum('l.debit');
    expect($credit('salary_tax_payable'))->toBe('6000.00')->and($credit('contributions_payable'))->toBe('2220.00')
        ->and($debit('employer_contributions'))->toBe('1850.00')->and($debit('salaries'))->toBe('150000.00')
        ->and(Ledgers::class)->not->toBeNull();
    // What the employee is owed is the net.
    $owed = (string) DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'wages_payable')
        ->selectRaw('sum(l.credit) - sum(l.debit) as b')->value('b');
    expect($owed)->toBe('143630.00');
});

it('caps a gross-based scheme, skips employees above its wage limit, and respects exemptions and the switches', function () {
    $pessi = ContributionScheme::query()->where('code', 'PESSI')->sole();
    $pessi->update(['is_active' => true]);
    $this->statutory->setMembers($pessi, [$this->nadia->id => '']);
    expect(statLine('2026-07-01', $this->nadia)->employer_contributions)->toBe('2220.00'); // 6% of the 37,000 cap

    $pessi->update(['max_wage' => '100000']);
    expect(statLine('2026-07-01', $this->nadia)->employer_contributions)->toBe('0.00');

    $this->statutory->setExemption($this->nadia, 'Disabled employee exemption');
    expect(statLine('2026-07-01', $this->nadia)->income_tax)->toBe('0.00');
    $this->statutory->setExemption($this->nadia, null);

    app(Settings::class)->setMany(['payroll.income_tax' => false, 'payroll.contributions' => false]);
    $off = statLine('2026-07-01', $this->nadia);
    expect($off->income_tax)->toBe('0.00')->and($off->statutory)->toBeNull()->and($off->net_payable)->toBe('150000.00');
});

it('validates tax slabs and keeps a used table', function () {
    expect(fn () => $this->statutory->validateSlabs([['from' => '0', 'to' => '100', 'fixed' => '0', 'rate' => '0'], ['from' => '200', 'to' => null, 'fixed' => '0', 'rate' => '5']]))
        ->toThrow(DocumentException::class, 'must start at 100')
        ->and(fn () => $this->statutory->validateSlabs([['from' => '0', 'to' => null, 'fixed' => '0', 'rate' => '0'], ['from' => '0', 'to' => null, 'fixed' => '0', 'rate' => '5']]))
        ->toThrow(DocumentException::class, 'Only the last');

    statLine('2026-07-01', $this->nadia, post: true);
    expect(fn () => $this->statutory->deleteTable(PayrollTaxTable::query()->sole()))->toThrow(DocumentException::class, 'used by posted payrolls');
});

it('manages the screen with permissions and shows the reports', function () {
    Livewire::test(StatutoryScreen::class)->set('income_tax', false)->call('saveSwitches')->assertHasNoErrors();
    expect(app(Settings::class)->get('payroll.income_tax'))->toBeFalse();

    Livewire::test(StatutoryScreen::class)->call('newTable')->set('table.name', 'Tax 2026-27')->set('table.effective_from', '2026-07-01')
        ->set('slabs', [['from' => '0', 'to' => '700000', 'fixed' => '0', 'rate' => '0'], ['from' => '700000', 'to' => '', 'fixed' => '0', 'rate' => '5']])
        ->call('saveTable')->assertHasNoErrors();
    expect(PayrollTaxTable::query()->count())->toBe(2);
    Livewire::test(StatutoryScreen::class)->call('newTable')->set('table.name', 'Bad')->set('table.effective_from', '2027-07-01')
        ->set('slabs', [['from' => '5', 'to' => '', 'fixed' => '0', 'rate' => '1']])->call('saveTable')->assertHasErrors('slabs');

    Livewire::test(StatutoryScreen::class)->call('newScheme')->set('scheme.code', 'SESSI')->set('scheme.name', 'Sindh social security')
        ->set('scheme.employer_rate', '6')->set('scheme.base_type', 'gross')->call('saveScheme')->assertHasNoErrors();
    expect(ContributionScheme::query()->where('code', 'SESSI')->exists())->toBeTrue();

    $viewer = userWith(['payroll_statutory.view']);
    $this->actingAs($viewer)->get(route('payroll.statutory'))->assertOk();
    Livewire::actingAs($viewer)->test(StatutoryScreen::class)->call('saveSwitches')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('payroll.statutory'))->assertForbidden();

    $this->actingAs(admin());
    app(Settings::class)->set('payroll.income_tax', true);
    statLine('2026-07-01', $this->nadia, post: true);
    $this->get(route('reports.show', ['key' => 'salary-tax', 'f' => ['from' => '2026-07-01', 'to' => '2026-07-31']]))->assertOk()->assertSee('Nadia')
        ->assertSee('4,583.00'); // the 2026-27 table added above applies: 5% of 1,100,000 ÷ 12
    $this->get(route('reports.show', ['key' => 'contributions', 'f' => ['from' => '2026-07-01', 'to' => '2026-07-31']]))->assertOk();
});
