<?php

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\Budgets;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Actions\PostVendorBill;
use App\Modules\Purchasing\Livewire\Bills\Form as BillForm;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\WorkflowWarnings;
use Carbon\Carbon;
use Livewire\Livewire;

/*
 * Vendor bills take expense and service lines with no goods receipt (they replace the separate
 * expense bill): Dr the account, Cr the vendor; budgets check each line's account.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->vendor = Vendor::factory()->create(['name' => 'City Electric']);
});

it('saves and posts a bill with only expense lines', function () {
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-11')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->call('addExpenseLine')
        ->set('expenseLines.0', ['gl_account_id' => (string) GlAccount::system('utilities')->id, 'description' => 'Electricity', 'amount' => '4500'])
        ->set('expenseLines.1', ['gl_account_id' => (string) GlAccount::system('rent')->id, 'description' => 'Warehouse rent', 'amount' => '20000'])
        ->call('save')->assertHasNoErrors();

    $bill = VendorBill::query()->sole();
    expect($bill->goods_amount)->toBe('24500.00')->and($bill->total)->toBe('24500.00')->and($bill->lines()->count())->toBe(2);

    app(PostVendorBill::class)(approver(DocumentWorkflow::class)->approve($bill));
    $ledgers = app(Ledgers::class);
    expect($ledgers->accountBalance(GlAccount::system('utilities')))->toBe('4500.00')
        ->and($ledgers->accountBalance(GlAccount::system('rent')))->toBe('20000.00')
        ->and($ledgers->partyBalance($this->vendor))->toBe('-24500.00')
        ->and($bill->fresh()->payableBalance())->toBe('24500.00');

    // The bill page and printout show the expense lines.
    $this->get(route('purchasing.bills.show', $bill))->assertOk()->assertSee('Warehouse rent');
    $this->get(route('purchasing.bills.print', $bill))->assertOk()->assertSee('Electricity');
});

it('refuses an expense line without an account or with a group or income account', function () {
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-12')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->set('expenseLines.0', ['gl_account_id' => '', 'description' => 'x', 'amount' => '100'])
        ->call('save')->assertHasErrors('expenseLines.0.amount');
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-13')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->set('expenseLines.0', ['gl_account_id' => (string) GlAccount::system('sales')->id, 'description' => 'x', 'amount' => '100'])
        ->call('save')->assertHasErrors('expenseLines.0.gl_account_id');
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-14')->set('bill_date', '2026-11-10')
        ->call('save')->assertHasErrors('quantities');

    // An account on a draft bill line cannot be deleted.
    $head = GlAccount::query()->create(['code' => '6810', 'name' => 'Tea', 'type' => 'expense', 'parent_id' => GlAccount::system('expenses')->id]);
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-15')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->set('expenseLines.0', ['gl_account_id' => (string) $head->id, 'description' => 'Tea', 'amount' => '100'])->call('save')->assertHasNoErrors();
    expect(fn () => $head->fresh()->delete())->toThrow(DocumentException::class);
});

it('checks each expense line against its account budget', function () {
    app(Settings::class)->set('finance.budget_control', 'warn');
    $budgets = app(Budgets::class);
    $budget = $budgets->create('FY-A', 'Original', app(FiscalYear::class)->start(Carbon::parse('2026-11-10')));
    $budgets->saveLine($budget, GlAccount::system('utilities')->id, null, null, array_fill_keys(['m01', 'm02', 'm03', 'm04', 'm05', 'm06', 'm07', 'm08', 'm09', 'm10', 'm11', 'm12'], '1000'));

    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-16')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->set('expenseLines.0', ['gl_account_id' => (string) GlAccount::system('rent')->id, 'description' => 'Rent', 'amount' => '500'])
        ->call('addExpenseLine')->set('expenseLines.1', ['gl_account_id' => (string) GlAccount::system('utilities')->id, 'description' => 'Electricity', 'amount' => '45000'])
        ->call('save')->assertHasNoErrors();
    approver(DocumentWorkflow::class)->approve(VendorBill::query()->sole());

    expect(collect(WorkflowWarnings::pull())->implode(' '))->toContain('Utilities budget');
});

it('lets a draft bill change its vendor', function () {
    Livewire::test(BillForm::class)->set('vendor_id', $this->vendor->id)->set('vendor_invoice_number', 'E-21')->set('bill_date', '2026-11-10')
        ->call('addExpenseLine')->set('expenseLines.0', ['gl_account_id' => (string) GlAccount::system('utilities')->id, 'description' => 'Electricity', 'amount' => '4500'])
        ->call('save')->assertHasNoErrors();
    $bill = VendorBill::query()->sole();
    $other = Vendor::factory()->create(['name' => 'Power Co']);

    Livewire::test(BillForm::class, ['bill' => $bill])->set('vendor_id', $other->id)->call('save')->assertHasNoErrors();
    expect($bill->fresh()->vendor_id)->toBe($other->id)->and($bill->fresh()->lines()->count())->toBe(1);
});
