<?php

use App\Models\User;
use App\Modules\Core\Console\SyncPermissions;
use App\Modules\Core\Livewire\Users\Form as UserForm;
use App\Modules\Core\Livewire\Users\Index as UserIndex;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Services\CreditNotes;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Finance\Models\Asset;
use App\Modules\Finance\Models\BankStatement;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\BankReconciliations;
use App\Modules\Finance\Services\Depreciation;
use App\Modules\Payroll\Support\PayrollPolicy;
use App\Modules\People\Models\Customer;
use App\Modules\Production\Models\Rejection;
use App\Modules\Production\Services\Rejections;
use App\Modules\Reports\Services\Reports;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\Planning;
use App\Modules\Sales\Services\Quotations;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Dates;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Livewire\Livewire;

/*
 * Fixes from the integrity audit: each test pins one way data could be corrupted
 * or a page could crash, on the demo company as loaded.
 */

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);
    $this->actingAs(User::role(SyncPermissions::ADMIN)->firstOrFail());
});

it('applies a credit note to its invoice inside the posting, and never beyond its total', function () {
    $invoice = Invoice::query()->where('number', 'INV-26-0002')->firstOrFail();
    $notes = app(CreditNotes::class);
    $note = $notes->save(null, ['customer_id' => $invoice->customer_id, 'invoice_id' => $invoice->id, 'credit_date' => '2026-11-20', 'reason' => 'Short shipped'],
        [['description' => 'Short shipped', 'amount' => '100']]);
    $note = $notes->post(approver(DocumentWorkflow::class)->approve($note));

    expect($note->unallocated())->toBe('0.00');
    expect(fn () => app(Invoices::class)->allocate($invoice->fresh(), $note, '1'))->toThrow(DocumentException::class, 'unallocated');
});

it('does not let rejection decisions cover more pieces than were rejected', function () {
    $rejection = Rejection::query()->whereDoesntHave('decisions')->firstOrFail();
    $service = app(Rejections::class);
    $service->decide($rejection, ['decision' => 'scrap', 'quantity' => (string) $rejection->quantity, 'reason' => 'Torn']);

    expect(fn () => $service->decide($rejection->fresh(), ['decision' => 'scrap', 'quantity' => '1', 'reason' => 'Again']))
        ->toThrow(DocumentException::class, 'still undecided');
});

it('refuses to remove an asset with posted depreciation', function () {
    $asset = Asset::query()->firstOrFail();
    app(Depreciation::class)->run(Carbon::parse('2026-12-01'));

    expect(fn () => $asset->fresh()->delete())->toThrow(DocumentException::class, 'posted depreciation');
    expect(Asset::query()->whereKey($asset->id)->exists())->toBeTrue();
});

it('gives a quotation its open quantity back when the order made from it is deleted or cancelled', function () {
    Illuminate\Support\Carbon::setTestNow('2026-11-15 10:00:00');   // its dates and numbers are from late 2026
    $quote = Quotation::query()->where('number', 'QT-26-0001')->firstOrFail();
    $quotations = app(Quotations::class);
    $orders = app(SalesOrders::class);

    $order = $quotations->convert($quote, null, '2026-12-01');
    expect($quote->lines()->get()->every(fn ($l) => Decimal_isZero($l->openQty())))->toBeTrue();

    $orders->deleteDraft($order);
    expect(SalesOrder::query()->whereKey($order->id)->exists())->toBeFalse()
        ->and($quote->lines()->get()->every(fn ($l) => Decimal_isZero($l->ordered_qty)))->toBeTrue();

    $order = $quotations->convert($quote->fresh(), null, '2026-12-01');
    $orders->cancel($order, 'Customer changed their mind');
    expect($quote->lines()->get()->every(fn ($l) => Decimal_isZero($l->ordered_qty)))->toBeTrue();
});

function Decimal_isZero(string $value): bool
{
    return Decimal::isZero($value);
}

it('deletes a draft with its lines in one step, and refuses once it is no longer a draft', function () {
    $draft = SalesOrder::query()->where('number', 'SO-26-0006')->firstOrFail();
    app(DocumentWorkflow::class)->deleteDraft($draft, fn ($o) => $o->lines()->delete());
    expect(SalesOrder::query()->whereKey($draft->id)->exists())->toBeFalse();

    $approved = SalesOrder::query()->where('number', 'SO-26-0002')->firstOrFail();
    expect(fn () => app(DocumentWorkflow::class)->deleteDraft($approved, fn ($o) => $o->lines()->delete()))
        ->toThrow(DocumentException::class, 'no longer a draft');
    expect($approved->lines()->count())->toBeGreaterThan(0);
});

it('does not plan, reserve or buy for an order line that is not open', function () {
    $cancelled = SalesOrder::query()->where('number', 'SO-26-0007')->firstOrFail()->lines()->firstOrFail();

    expect(fn () => app(Planning::class)->reserveFree($cancelled))->toThrow(DocumentException::class, 'not open for planning');
});

it('shows a report instead of an error page for tampered filters', function () {
    $report = app(Reports::class)->find('cash-flow');

    expect($report->clean(['from' => 'junk', 'to' => '2026-02-30', 'currency' => ['x']]))
        ->toMatchArray(['from' => $report->defaults()['from'], 'to' => $report->defaults()['to']]);
    $this->get(route('reports.show', ['key' => 'cash-flow', 'f' => ['from' => 'junk', 'to' => '2026-13-01']]))->assertOk();
    expect(Dates::isYmd('2026-13-01'))->toBeFalse()->and(Dates::isYmd('2026-12-31'))->toBeTrue();
});

it('lets only an administrator give the Admin role or change an administrator', function () {
    $manager = userWith(['users.view', 'users.edit', 'users.create']);
    $admin = User::role(SyncPermissions::ADMIN)->firstOrFail();
    $clerk = User::query()->where('email', 'sales@demo.test')->firstOrFail();
    $this->actingAs($manager);

    Livewire::test(UserForm::class, ['user' => $clerk])->set('roles', [SyncPermissions::ADMIN])->call('save')->assertHasErrors(['roles']);
    Livewire::test(UserForm::class, ['user' => $admin])->set('password', 'Changed@12345')->set('password_confirmation', 'Changed@12345')
        ->call('save')->assertHasErrors(['roles']);
    Livewire::test(UserIndex::class)->call('toggleActive', $admin->id);

    expect($clerk->fresh()->hasRole(SyncPermissions::ADMIN))->toBeFalse()
        ->and($admin->fresh()->is_active)->toBeTrue();
});

it('blocks deleting records that drafts or setup still use', function () {
    $customer = Customer::query()->create(['name' => 'New buyer', 'currency_code' => 'USD', 'is_active' => true]);
    $quote = Quotation::query()->firstOrFail();
    Quotation::query()->whereKey($quote->id)->update(['customer_id' => $customer->id]);
    expect(fn () => $customer->delete())->toThrow(DocumentException::class);

    $parent = GlAccount::query()->create(['code' => '6999', 'name' => 'Misc heads', 'type' => 'expense', 'is_group' => true]);
    GlAccount::query()->create(['code' => '6999-01', 'name' => 'Tea', 'type' => 'expense', 'parent_id' => $parent->id]);
    expect(fn () => $parent->delete())->toThrow(DocumentException::class);
});

it('books a bank line only once, even when "create entry" is clicked twice', function () {
    $bank = MoneyAccount::query()->where('currency_code', 'PKR')->where('type', MoneyAccount::BANK)->firstOrFail();
    $statement = BankStatement::query()->create(['money_account_id' => $bank->id, 'file_name' => 'stmt.csv', 'file_hash' => str_repeat('a', 64)]);
    $line = BankStatementLine::query()->create(['bank_statement_id' => $statement->id, 'money_account_id' => $bank->id, 'line_date' => '2026-12-05',
        'description' => 'Bank charges', 'amount' => '-250.00']);
    $head = GlAccount::system('bank_charges');
    $service = app(BankReconciliations::class);

    $service->createEntry($line, $head);
    expect(fn () => $service->createEntry($line->fresh(), $head))->toThrow(DocumentException::class, 'already matched');
});

it('never divides payroll by zero daily hours', function () {
    $policy = PayrollPolicy::fromArray(null, 'Test', ['dailyHours' => '0.00']);

    expect($policy->dailyHours)->toBe('8');
});
