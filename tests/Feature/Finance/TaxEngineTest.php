<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Services\Settings;
use App\Modules\Delivery\Services\CreditNotes;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Delivery\Services\Packing;
use App\Modules\Finance\Actions\PostPayment;
use App\Modules\Finance\Livewire\Taxes\Index as TaxesScreen;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Models\TaxLine;
use App\Modules\Finance\Models\TaxRule;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\Receipts;
use App\Modules\Finance\Services\TaxEngine;
use App\Modules\Finance\Services\TaxSetup;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockStatus;
use App\Modules\Inventory\Services\StockBucket;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Inventory\Services\StockSource;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Vendor;
use App\Modules\Reports\Services\Reports;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\TestDocument;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->engine = app(TaxEngine::class);
    $this->ledgers = app(Ledgers::class);
    $this->furtherAccount = GlAccount::query()->create(['code' => '2590', 'name' => 'Further Tax Payable', 'type' => 'liability', 'term' => 'current']);
    $this->gst = TaxCode::query()->create(['code' => 'GST', 'name' => 'Sales tax', 'type' => 'output', 'rate' => '18']);
    $this->ft = TaxCode::query()->create(['code' => 'FT', 'name' => 'Further tax', 'type' => 'extra', 'rate' => '4', 'gl_account_id' => $this->furtherAccount->id]);
    $this->single = TaxGroup::query()->create(['code' => 'GST18', 'name' => 'Sales tax 18%']);
    $this->single->codes()->attach($this->gst->id, ['sort_order' => 0]);
    $this->double = TaxGroup::query()->create(['code' => 'GST18-FT', 'name' => 'Sales tax + further tax']);
    $this->double->codes()->attach([$this->gst->id => ['sort_order' => 0], $this->ft->id => ['sort_order' => 1]]);
    $this->customer = Customer::factory()->create(['name' => 'Local Buyer', 'currency_code' => 'PKR', 'tax_status' => 'unregistered']);
});

function taxLine(string $amount, Collection|array $codes): array
{
    return ['amount' => $amount, 'codes' => collect($codes)];
}

/** A dispatched delivery line of $qty × $price for the test customer. */
function dispatchedLine(string $qty = '10', string $price = '100'): int
{
    $variant = Item::factory()->finished()->create()->variants()->first();
    DB::transaction(function () use ($variant, $qty) {
        $doc = TestDocument::create(['number' => 'TD-'.uniqid(), 'document_date' => '2026-11-01']);
        $lot = app(StockLedger::class)->createLot($variant->id, 'purchased', '10', Carbon::parse('2026-11-01'));
        app(StockLedger::class)->receive(new StockBucket($variant->id, null, StockStatus::AVAILABLE, Location::mainStore()->id, $lot->id), $qty, new StockSource($doc, Carbon::parse('2026-11-01')));
    });
    $order = approver(DocumentWorkflow::class)->approve(app(SalesOrders::class)->save(null, ['customer_id' => test()->customer->id, 'order_date' => '2026-11-01'], [[
        'item_variant_id' => $variant->id, 'description' => '', 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => '', 'due_date' => null]]));
    $d = app(Deliveries::class)->allocate(app(Deliveries::class)->save(null, ['customer_id' => test()->customer->id, 'delivery_date' => '2026-11-05'], [['sales_order_line_id' => $order->lines()->first()->id, 'quantity' => $qty]]));
    app(Packing::class)->addCarton($d, [], [$d->lines()->value('id') => $qty]);
    app(Packing::class)->complete($d);

    return app(Deliveries::class)->dispatch($d->fresh())->lines()->value('id');
}

function balanceOf(string|GlAccount $account): string
{
    return app(Ledgers::class)->accountBalance($account instanceof GlAccount ? $account : GlAccount::system($account), 'PKR');
}

it('calculates exclusive, inclusive, multi-tax and compound lines', function () {
    // Exclusive: 1,000 + 18% + 4% (both on the net).
    $r = $this->engine->calculate([taxLine('1000', [$this->gst, $this->ft])], false)[0];
    expect($r['net'])->toBe('1000.00')->and($r['tax'])->toBe('220.00')->and(array_column($r['taxes'], 'amount'))->toBe(['180.00', '40.00']);

    // Inclusive: 1,220 contains 18% + 4% of 1,000.
    $r = $this->engine->calculate([taxLine('1220', [$this->gst, $this->ft])], true)[0];
    expect($r['net'])->toBe('1000.00')->and($r['tax'])->toBe('220.00');

    // Compound: 10% charged on 1,000 + 180.
    $compound = TaxCode::query()->create(['code' => 'CMP', 'name' => 'Compound', 'type' => 'extra', 'rate' => '10', 'is_compound' => true]);
    $r = $this->engine->calculate([taxLine('1000', [$this->gst, $compound])], false)[0];
    expect(array_column($r['taxes'], 'amount'))->toBe(['180.00', '118.00'])->and($r['taxes'][1]['base'])->toBe('1180.00');

    // Inclusive with an awkward amount: net + tax is exactly what was entered.
    $r = $this->engine->calculate([taxLine('999.99', [$this->gst])], true)[0];
    expect(Decimal::add($r['net'], $r['tax']))->toBe('999.99');
});

it('rounds per line or per document as set', function () {
    $lines = [taxLine('0.10', [$this->gst]), taxLine('0.10', [$this->gst]), taxLine('0.10', [$this->gst])];
    // 0.018 each: per line 0.02 × 3 = 0.06; per document 0.054 → 0.05.
    $perLine = $this->engine->calculate($lines, false, 'line');
    $perDoc = $this->engine->calculate($lines, false, 'document');
    expect(Decimal::sum(array_column($perLine, 'tax')))->toBe('0.06')->and(Decimal::sum(array_column($perDoc, 'tax')))->toBe('0.05');

    app(Settings::class)->set('tax.rounding', 'document');
    expect($this->engine->rounding())->toBe('document');
});

it('ignores codes outside their dates, and withholding codes on lines', function () {
    $this->ft->update(['effective_from' => '2027-01-01']);
    expect($this->engine->codes($this->double->id, Carbon::parse('2026-12-31'))->pluck('code')->all())->toBe(['GST'])
        ->and($this->engine->codes($this->double->id, Carbon::parse('2027-01-01'))->pluck('code')->all())->toBe(['GST', 'FT']);
});

it('posts a multi-tax invoice to each tax account, and a credit note reverses them', function () {
    $line = dispatchedLine('10', '100');
    $invoice = app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06'], [['delivery_line_id' => $line, 'tax_group_id' => $this->double->id]]);
    expect($invoice->tax_total)->toBe('220.00')->and($invoice->total)->toBe('1220.00')
        ->and(TaxLine::query()->count())->toBe(2);
    app(Invoices::class)->post(approver(DocumentWorkflow::class)->approve($invoice));

    expect(balanceOf('taxes_payable'))->toBe('-180.00')->and(balanceOf($this->furtherAccount))->toBe('-40.00')
        ->and(balanceOf('sales'))->toBe('-1000.00')->and(balanceOf('accounts_receivable'))->toBe('1220.00');

    $note = app(CreditNotes::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_id' => $invoice->id, 'credit_date' => '2026-11-20', 'reason' => 'Full credit'],
        [['description' => 'All returned', 'amount' => '1000', 'tax_group_id' => $this->double->id]]);
    expect($note->total)->toBe('1220.00');
    app(CreditNotes::class)->post(approver(DocumentWorkflow::class)->approve($note));

    expect(balanceOf('taxes_payable'))->toBe('0.00')->and(balanceOf($this->furtherAccount))->toBe('0.00')->and(balanceOf('accounts_receivable'))->toBe('0.00');
});

it('works the tax back out of tax-inclusive prices', function () {
    $line = dispatchedLine('1', '1220');
    $invoice = app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06', 'prices_include_tax' => true],
        [['delivery_line_id' => $line, 'tax_group_id' => $this->double->id]]);
    expect($invoice->total)->toBe('1220.00')->and($invoice->tax_total)->toBe('220.00')->and($invoice->lines()->value('amount'))->toBe('1000.00');
});

it('defaults the tax from the rules and needs permission to change it', function () {
    TaxRule::query()->create(['direction' => 'sales', 'party_status' => 'registered', 'tax_group_id' => $this->single->id]);
    TaxRule::query()->create(['direction' => 'sales', 'party_status' => 'unregistered', 'tax_group_id' => $this->double->id]);
    TaxRule::query()->create(['direction' => 'sales', 'item_category' => 'exempt', 'tax_group_id' => null]);
    expect($this->engine->defaultGroup('sales', 'unregistered', null))->toBe($this->double->id)
        ->and($this->engine->defaultGroup('sales', 'registered', 'standard'))->toBe($this->single->id)
        ->and($this->engine->defaultGroup('sales', null, 'exempt'))->toBeNull()
        ->and($this->engine->defaultGroup('purchases', 'registered', null))->toBeNull();

    // No group given: the unregistered customer's default (sales tax + further tax) applies.
    $invoice = app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06'], [['delivery_line_id' => dispatchedLine()]]);
    expect($invoice->lines()->value('tax_group_id'))->toBe($this->double->id)->and($invoice->tax_total)->toBe('220.00');

    // Choosing another group without tax_codes.override is refused.
    $this->actingAs(userWith(['invoices.create']));
    expect(fn () => app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06'],
        [['delivery_line_id' => dispatchedLine(), 'tax_group_id' => $this->single->id]]))->toThrow(DocumentException::class, 'permission');
    $this->actingAs(userWith(['invoices.create', 'tax_codes.override']));
    expect(app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06'],
        [['delivery_line_id' => dispatchedLine(), 'tax_group_id' => $this->single->id]])->tax_total)->toBe('180.00');
});

it('withholds tax at payment and when the customer pays', function () {
    $vendor = Vendor::factory()->create(['name' => 'Supplier']);
    $wht = TaxCode::query()->create(['code' => 'WHT', 'name' => 'Withholding on supplies', 'type' => 'wht_purchases', 'rate' => '5.5']);
    $cash = MoneyAccount::cashBook();
    DB::transaction(fn () => app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-11-01'), 'PKR', 'Capital'))->debit($cash, '100000')->credit('owner_capital', '100000')));

    $payment = DB::transaction(fn () => Payment::create(['number' => 'PAY-W', 'payment_date' => '2026-11-07', 'payee_kind' => 'vendor', 'payee_type' => $vendor->getMorphClass(), 'payee_id' => $vendor->id,
        'money_account_id' => $cash->id, 'amount' => '10000', 'withholding_tax_code_id' => $wht->id, 'withholding_amount' => $this->engine->withholding($wht, '10000')]));
    app(PostPayment::class)(approver(DocumentWorkflow::class)->approve($payment));

    // The vendor is settled for 10,000; cash pays 9,450; 550 is owed to the tax authority.
    expect(balanceOf('vendor_advances'))->toBe('10000.00')->and(balanceOf('withholding_payable'))->toBe('-550.00')
        ->and(app(Ledgers::class)->moneyBalance($cash))->toBe('90550.00');

    // A customer withholding 5.5% of a receipt.
    $suffered = TaxCode::query()->create(['code' => 'WHT-C', 'name' => 'Withheld by customer', 'type' => 'wht_sales', 'rate' => '5.5']);
    $receipt = app(Receipts::class)->save(null, ['receipt_date' => '2026-11-20', 'customer_id' => $this->customer->id, 'amount' => '1000', 'money_account_id' => $cash->id],
        [['gl_account_id' => null, 'tax_code_id' => $suffered->id, 'amount' => '55']], []);
    app(Receipts::class)->post(approver(DocumentWorkflow::class)->approve($receipt));
    expect(balanceOf('withholding_receivable'))->toBe('55.00');

    $rows = app(Reports::class)->find('withholding-summary')->rows(['from' => '2026-11-01', 'to' => '2026-11-30']);
    expect($rows->pluck('tax', 'party')->all())->toBe(['Supplier' => '550.00', 'Local Buyer' => '55.00']);
});

it('reports output tax by code, less credit notes', function () {
    $invoice = app(Invoices::class)->save(null, ['customer_id' => $this->customer->id, 'invoice_date' => '2026-11-06'], [['delivery_line_id' => dispatchedLine('10', '100'), 'tax_group_id' => $this->double->id]]);
    app(Invoices::class)->post(approver(DocumentWorkflow::class)->approve($invoice));
    $note = app(CreditNotes::class)->save(null, ['customer_id' => $this->customer->id, 'credit_date' => '2026-11-20', 'reason' => 'Discount'], [['description' => 'Discount', 'amount' => '100', 'tax_group_id' => $this->single->id]]);
    app(CreditNotes::class)->post(approver(DocumentWorkflow::class)->approve($note));

    $rows = app(Reports::class)->find('sales-tax-return')->rows(['from' => '2026-11-01', 'to' => '2026-11-30'])->keyBy('code');
    expect($rows['GST']['base'])->toBe('900.00')->and($rows['GST']['tax'])->toBe('162.00')
        ->and($rows['FT']['tax'])->toBe('40.00');
});

it('manages codes, groups and rules with permissions, and loads the country pack defaults', function () {
    $added = app(TaxSetup::class)->loadPackDefaults();
    expect($added['codes'])->toBeGreaterThan(3)->and(TaxCode::query()->where('code', 'GST-IN')->exists())->toBeTrue()
        ->and(TaxRule::query()->count())->toBe($added['rules']);
    expect(app(TaxSetup::class)->loadPackDefaults())->toBe(['codes' => 0, 'groups' => 0, 'rules' => 0]);

    Livewire::test(TaxesScreen::class)->call('createCode')->set('code.code', 'VAT5')->set('code.name', 'VAT 5%')->set('code.rate', '5')->call('saveCode')->assertHasNoErrors();
    Livewire::test(TaxesScreen::class)->call('createCode')->set('code.code', 'VAT5')->set('code.rate', '150')->set('code.type', 'nope')->call('saveCode')
        ->assertHasErrors(['code.code' => 'unique', 'code.rate', 'code.type', 'code.name']);

    // A used code cannot change rate.
    TaxLine::query()->create(['taxable_type' => 'x', 'taxable_id' => 1, 'tax_code_id' => $this->gst->id, 'rate' => '18', 'base' => '100', 'amount' => '18']);
    Livewire::test(TaxesScreen::class)->call('editCode', $this->gst->id)->set('code.rate', '17')->call('saveCode')->assertHasErrors('code.rate');

    Livewire::test(TaxesScreen::class)->call('createGroup')->set('group_code', 'G2')->set('group_name', 'Two')->set('group_codes', [$this->ft->id, $this->gst->id])->call('saveGroup')->assertHasNoErrors();
    expect(TaxGroup::query()->where('code', 'G2')->sole()->codes->pluck('code')->all())->toBe(['FT', 'GST']);

    $this->actingAs(userWith(['tax_codes.view']));
    $this->get(route('finance.taxes'))->assertOk()->assertSee('GST');
    Livewire::test(TaxesScreen::class)->call('createCode')->set('code.code', 'X')->set('code.name', 'X')->set('code.rate', '1')->call('saveCode')->assertForbidden();
    Livewire::test(TaxesScreen::class)->call('loadDefaults')->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('finance.taxes'))->assertForbidden();
});
