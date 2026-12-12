<?php

use App\Modules\Core\Models\Lookup;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Payroll\Livewire\BankFiles\Index as BankFilesScreen;
use App\Modules\Payroll\Models\BankFileTemplate;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankTransfers;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Services\SalaryHistory;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Validation\Iban;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $staff = [
        ['Amna', '60000', ['iban' => 'PK56MEZN0001234567890123', 'bank_name' => 'Meezan Bank', 'bank_branch' => 'Gulberg', 'bank_account_title' => '=Amna Khan']],
        ['Bilal', '40000', ['iban' => 'PK34HABB0009876543210987', 'bank_name' => 'HBL']],
        ['Chand', '30000', ['bank_account_number' => '00123456', 'bank_name' => 'Meezan Bank']],
        ['Dawood', '25000', []],
    ];
    foreach ($staff as [$name, $salary, $bank]) {
        $e = Employee::factory()->create(['name' => $name, 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => $salary, 'join_date' => '2025-01-01'] + $bank);
        app(SalaryHistory::class)->add($e, SalaryRevision::MONTHLY, $salary, Carbon::parse('2025-01-01'));
    }
    $this->run = app(Payrolls::class)->create(Carbon::parse('2026-01-01'));
});

function bankPostRun(PayrollRun $run): PayrollRun
{
    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));

    return $run->refresh();
}

function bankTemplate(array $overrides = []): BankFileTemplate
{
    return BankFileTemplate::query()->create($overrides + [
        'name' => 'Meezan bulk', 'bank_match' => 'meezan', 'format' => 'csv', 'delimiter' => ',', 'include_header' => true, 'date_format' => 'd/m/Y',
        'amount_decimals' => 2, 'decimal_mark' => '.', 'narration' => 'Salary {month}',
        'columns' => [
            ['field' => 'serial', 'header' => 'Sr'], ['field' => 'account_title', 'header' => 'Title'], ['field' => 'account_or_iban', 'header' => 'Account'],
            ['field' => 'amount', 'header' => 'Amount'], ['field' => 'payment_date', 'header' => 'Date'], ['field' => 'narration', 'header' => 'Narration'],
            ['field' => 'fixed', 'header' => 'Type', 'value' => 'IBFT'],
        ],
    ]);
}

it('checks IBANs by length and checksum', function () {
    $ok = fn (string $v) => Validator::make(['iban' => $v], ['iban' => [new Iban]])->passes();
    expect($ok('PK56MEZN0001234567890123'))->toBeTrue()
        ->and($ok('pk56 mezn 0001 2345 6789 0123'))->toBeTrue()
        ->and($ok('PK56MEZN0001234567890124'))->toBeFalse()
        ->and($ok('PK56MEZN000123456789012'))->toBeFalse()
        ->and($ok('GB82WEST12345698765432'))->toBeTrue()
        ->and(Iban::normalise('pk56 mezn 0001 2345 6789 0123'))->toBe('PK56MEZN0001234567890123');
});

it('splits a posted payroll into banks and cash', function () {
    expect(fn () => app(BankTransfers::class)->split($this->run))->toThrow(DocumentException::class);
    bankPostRun($this->run);
    $split = app(BankTransfers::class)->split($this->run);
    expect($split['banks']->keys()->sort()->values()->all())->toBe(['HBL', 'Meezan Bank'])
        ->and($split['banks']['Meezan Bank']->pluck('employee.name')->all())->toBe(['Amna', 'Chand'])
        ->and($split['cash']->pluck('employee.name')->all())->toBe(['Dawood']);

    // Paid in cash by choice even with an IBAN.
    $cash = Lookup::query()->where('type', 'payment_method')->where('name', 'Cash')->value('id')
        ?? Lookup::query()->create(['type' => 'payment_method', 'name' => 'Cash'])->id;
    Employee::query()->where('name', 'Bilal')->update(['payment_method_id' => $cash]);
    $split = app(BankTransfers::class)->split($this->run);
    expect($split['banks']->keys()->all())->toBe(['Meezan Bank'])->and($split['cash']->pluck('employee.name')->all())->toBe(['Bilal', 'Dawood']);
});

it('writes the transfer file in the layout of the template', function () {
    bankPostRun($this->run);
    $template = bankTemplate();
    $rows = app(BankTransfers::class)->rows($this->run, $template, null, Carbon::parse('2026-02-01'), null);
    expect($rows[0])->toBe(['Sr', 'Title', 'Account', 'Amount', 'Date', 'Narration', 'Type'])
        ->and($rows)->toHaveCount(3) // header + Amna and Chand (Meezan only)
        ->and($rows[1])->toBe(['1', "'=Amna Khan", 'PK56MEZN0001234567890123', '60000.00', '01/02/2026', 'Salary '.$this->run->monthLabel(), 'IBFT'])
        ->and($rows[2][2])->toBe('00123456');

    $template->update(['include_header' => false, 'amount_decimals' => 0, 'decimal_mark' => ',', 'date_format' => 'Ymd', 'delimiter' => ';', 'bank_match' => null]);
    $csv = (string) $this->get(route('payroll.runs.bank-file', [$this->run, $template]).'?date=2026-02-05&bank=HBL')->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')->getContent();
    expect(trim($csv))->toBe('1;Bilal;PK34HABB0009876543210987;40000;20260205;"Salary '.$this->run->monthLabel().'";IBFT');
});

it('downloads xlsx files, prints the advice letter and the cash list', function () {
    bankPostRun($this->run);
    $bank = app(MoneyAccounts::class)->create(['name' => 'Company Meezan', 'type' => MoneyAccount::BANK, 'currency_code' => base_currency(), 'bank_name' => 'Meezan Bank', 'account_number' => '9988776655']);
    $xlsx = bankTemplate(['format' => 'xlsx', 'name' => 'Excel layout']);
    $this->get(route('payroll.runs.bank-file', [$this->run, $xlsx]))->assertOk()->assertDownload();
    $this->get(route('payroll.runs.bank-advice', $this->run).'?account='.$bank->id.'&bank=Meezan+Bank')->assertOk()->assertSee('Amna')->assertSee('9988776655')->assertDontSee('Bilal');
    $this->get(route('payroll.runs.cash-sheet', $this->run))->assertOk()->assertSee('Dawood')->assertDontSee('Amna');
    $this->get(route('payroll.runs.show', $this->run))->assertOk()->assertSee('Pay by bank')->assertSee('Advice letter');
});

it('refuses drafts, missing permissions and inactive layouts', function () {
    $template = bankTemplate();
    $this->get(route('payroll.runs.bank-advice', $this->run))->assertForbidden();
    bankPostRun($this->run);
    $this->actingAs(userWith(['payroll.view', 'payroll.print', 'payroll.export']));
    $this->get(route('payroll.runs.bank-advice', $this->run))->assertForbidden(); // no salary.view
    $this->actingAs(userWith(['payroll.view', 'payroll.export', 'salary.view']));
    $this->get(route('payroll.runs.bank-advice', $this->run))->assertForbidden();
    $this->get(route('payroll.runs.bank-file', [$this->run, $template]))->assertOk();
    $template->update(['is_active' => false]);
    $this->get(route('payroll.runs.bank-file', [$this->run, $template]))->assertNotFound();
});

it('manages layouts on the screen with permission checks', function () {
    Livewire::test(BankFilesScreen::class)->call('create')->set('template.name', 'HBL file')->set('template.bank_match', 'HBL')
        ->call('addColumn')->set('columns.4.field', 'fixed')->set('columns.4.value', 'SAL')->call('moveColumn', 4, -1)
        ->call('save')->assertHasNoErrors();
    $t = BankFileTemplate::query()->sole();
    expect(collect($t->columns)->pluck('field')->all())->toBe(['account_title', 'account_or_iban', 'amount', 'fixed', 'narration'])
        ->and($t->columns[3]['value'])->toBe('SAL')->and($t->columns[3]['header'])->toBe('Fixed text');

    Livewire::test(BankFilesScreen::class)->call('create')->set('columns', [])->set('template.name', '')->call('save')->assertHasErrors(['template.name', 'columns']);
    Livewire::test(BankFilesScreen::class)->call('create')->set('columns.0.field', 'password')->call('save')->assertHasErrors(['columns.0.field']);

    $this->actingAs(userWith(['bank_file_templates.view']));
    $this->get(route('payroll.bank-files'))->assertOk();
    Livewire::test(BankFilesScreen::class)->call('create')->set('template.name', 'X')->call('save')->assertForbidden();
    Livewire::test(BankFilesScreen::class)->call('delete', $t->id)->assertForbidden();
    $this->actingAs(userWith([]))->get(route('payroll.bank-files'))->assertForbidden();
});

it('validates and normalises the employee IBAN', function () {
    $e = Employee::query()->where('name', 'Dawood')->sole();
    expect(fn () => Validator::make(['iban' => 'PK00XXXX'], ['iban' => [new Iban]])->validate())->toThrow(ValidationException::class);
    $e->update(['iban' => Iban::normalise('pk34 habb 0009 8765 4321 0987')]);
    expect($e->fresh()->iban)->toBe('PK34HABB0009876543210987');
});
