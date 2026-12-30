<?php

use App\Modules\Core\Livewire\Setup\Wizard;
use App\Modules\Core\Services\Settings;
use App\Modules\Core\Services\SetupWizard;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\CoaTemplates;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Opening\Services\Openings;
use App\Modules\Reports\Services\Reports;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
});

function wizardCsv(array $rows): string
{
    $path = storage_path('framework/testing/setup-'.uniqid().'.csv');
    @mkdir(dirname($path), 0777, true);
    $f = fopen($path, 'w');
    fputcsv($f, array_keys($rows[0]));
    foreach ($rows as $r) {
        fputcsv($f, array_values($r));
    }
    fclose($f);

    return $path;
}

it('runs the wizard end to end into a working company with a balanced opening trial balance', function () {
    $wizard = app(SetupWizard::class);
    expect($wizard->complete())->toBeFalse()->and($wizard->next())->toBe('company');
    $this->get(route('dashboard'))->assertSee('Continue setup');

    Livewire::test(Wizard::class)
        ->assertSet('step', 'company')
        ->set('name', 'Sialkot Gloves Ltd')->set('address', 'Small Industries Estate')->set('email', 'info@example.com')->call('saveCompany')->assertHasNoErrors()
        ->assertSet('step', 'regional')
        ->set('country_pack', 'PK')->call('saveRegional')->assertHasNoErrors()
        ->assertSet('step', 'modules')
        ->set('edition', 'manufacturing')->call('saveModules')->assertHasNoErrors()
        ->assertSet('step', 'chart')
        ->set('template', 'trading')->call('loadTemplate')
        ->set('accounts.0.name', 'Petty Cash')          // codes and names can be edited before applying
        ->call('applyChart')->assertHasNoErrors()
        ->assertSet('step', 'tax_codes')
        ->call('markDone', 'tax_codes')->call('markDone', 'numbering')->call('markDone', 'approvals')->call('markDone', 'period_lock')->call('markDone', 'users')
        ->assertSet('step', 'opening');

    expect(app(Settings::class)->get('company.name'))->toBe('Sialkot Gloves Ltd')
        ->and(modules()->edition())->toBe('manufacturing')
        ->and(GlAccount::system('cash')->name)->toBe('Petty Cash')
        ->and(GlAccount::query()->where('name', 'Sales Commission')->exists())->toBeTrue()
        ->and($wizard->done('opening'))->toBeFalse();

    // Hand over to Opening: cash and owner balances, then lock go-live.
    $openings = app(Openings::class);
    $batch = $openings->import('cash_banks', wizardCsv([['account' => MoneyAccount::cashBook()->name, 'currency' => base_currency(), 'amount' => '250000']]), 'cash.csv', '2026-10-31');
    expect($batch->error_count)->toBe(0);
    $openings->post(approver(DocumentWorkflow::class)->approve($batch));
    $openings->lockGoLive('Setup finished');

    expect($wizard->complete())->toBeTrue()->and($wizard->readOnly())->toBeTrue();

    $report = app(Reports::class)->find('trial-balance');
    $rows = $report->rows(['from' => '2026-01-01', 'to' => '2026-12-31', 'currency' => base_currency()]);
    $totals = $rows->firstWhere('account', 'Total');
    expect($totals['closing_dr'])->toBe($totals['closing_cr'])->and($totals['closing_dr'])->toBe('250000.00');

    // Read-only after go-live.
    Livewire::test(Wizard::class)->set('name', 'Changed')->call('saveCompany');
    expect(app(Settings::class)->get('company.name'))->toBe('Sialkot Gloves Ltd');
    $this->get(route('dashboard'))->assertDontSee('Continue setup');
});

it('is resumable and shows a checklist', function () {
    app(SetupWizard::class)->mark('numbering');
    $this->get(route('core.setup'))->assertOk()->assertSee('Chart of accounts')->assertSee('1 of 10 steps done', false);

    // Resumes at the first step not done.
    Livewire::test(Wizard::class)->assertSet('step', 'company');
    app(Settings::class)->set('company.name', 'Acme');
    Livewire::test(Wizard::class)->assertSet('step', 'regional');
});

it('validates chart templates and refuses them once journals exist', function () {
    $templates = app(CoaTemplates::class);
    expect(array_keys($templates->all()))->toBe(['manufacturing', 'trading']);
    foreach (array_keys($templates->all()) as $key) {
        expect($templates->problems($templates->accounts($key)))->toBe([]);
    }

    $rows = $templates->accounts('manufacturing');
    $broken = array_values(array_filter($rows, fn ($r) => $r['system_key'] !== 'cash'));
    $broken[1]['code'] = $broken[0]['code'];
    expect($templates->problems($broken))->toContain('The system account cash is missing.', "Account code {$broken[0]['code']} is used more than once.");
    Livewire::test(Wizard::class)->set('step', 'chart')->set('template', 'manufacturing')->call('loadTemplate')
        ->set('accounts.3.code', '')->call('applyChart')->assertHasErrors('accounts.3.code');

    $templates->apply('manufacturing', $rows);
    $cash = MoneyAccount::cashBook();
    $mm = app(MoneyMovements::class);
    $mm->postVoucher(approver(DocumentWorkflow::class)->approve($mm->saveVoucher(null, ['voucher_date' => '2026-10-01', 'description' => 'Float'], [
        ['account' => 'money:'.$cash->id, 'debit' => '10'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '10']])));
    expect(fn () => $templates->apply('trading', $templates->accounts('trading')))->toThrow(DocumentException::class, 'already posted');
});

it('needs settings.edit to change anything', function () {
    $this->actingAs(userWith(['settings.view']));
    $this->get(route('core.setup'))->assertOk();
    Livewire::test(Wizard::class)->set('name', 'X')->call('saveCompany')->assertForbidden();
    Livewire::test(Wizard::class)->call('markDone', 'users')->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('core.setup'))->assertForbidden();
});
