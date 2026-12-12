<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Delivery\Services\Packing;
use App\Modules\Finance\Livewire\Dimensions\Index as DimScreen;
use App\Modules\Finance\Models\Dimension;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockStatus;
use App\Modules\Inventory\Services\StockBucket;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Inventory\Services\StockSource;
use App\Modules\People\Models\Customer;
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
    $this->dept = Dimension::query()->create(['slot' => 1, 'name' => 'Department']);
    $this->line = Dimension::query()->create(['slot' => 2, 'name' => 'Product line']);
    $this->prod = DimensionValue::query()->create(['dimension_id' => $this->dept->id, 'code' => 'PROD', 'name' => 'Production']);
    $this->admin = DimensionValue::query()->create(['dimension_id' => $this->dept->id, 'code' => 'ADMIN', 'name' => 'Administration']);
    $this->gloves = DimensionValue::query()->create(['dimension_id' => $this->line->id, 'code' => 'GLV', 'name' => 'Gloves']);
    $this->cash = MoneyAccount::cashBook();
});

function voucher(array $lines, string $date = '2026-11-10')
{
    $mm = app(MoneyMovements::class);

    return $mm->postVoucher(approver(DocumentWorkflow::class)->approve($mm->saveVoucher(null, ['voucher_date' => $date, 'description' => 'Test'], $lines)));
}

it('records dimension values on journal lines and requires them where set', function () {
    GlAccount::system('rent')->update(['requires_dimension1' => true]);
    $cash = 'money:'.$this->cash->id;
    voucher([['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100000'], ['account' => $cash, 'debit' => '100000']]);

    expect(fn () => voucher([['account' => 'gl:'.GlAccount::system('rent')->id, 'debit' => '5000'], ['account' => $cash, 'credit' => '5000']]))
        ->toThrow(DocumentException::class, 'needs a Department');

    $v = voucher([['account' => 'gl:'.GlAccount::system('rent')->id, 'debit' => '5000', 'dimension1_id' => $this->admin->id, 'dimension2_id' => $this->gloves->id], ['account' => $cash, 'credit' => '5000']]);
    $rent = JournalLine::query()->where('gl_account_id', GlAccount::system('rent')->id)->sole();
    expect($rent->dimension1_id)->toBe($this->admin->id)->and($rent->dimension2_id)->toBe($this->gloves->id);

    // A reversal keeps the values.
    $journal = $v->fresh()->journal_id ? Journal::query()->find($v->fresh()->journal_id) : null;
    DB::transaction(fn () => app(JournalPoster::class)->reverse($journal, Carbon::parse('2026-11-11'), 'Wrong'));
    expect(JournalLine::query()->where('gl_account_id', GlAccount::system('rent')->id)->pluck('dimension1_id')->unique()->all())->toBe([$this->admin->id]);

    // A switched-off dimension is neither required nor recorded.
    $this->dept->update(['is_active' => false]);
    voucher([['account' => 'gl:'.GlAccount::system('rent')->id, 'debit' => '100'], ['account' => $cash, 'credit' => '100']]);
    expect(JournalLine::query()->where('gl_account_id', GlAccount::system('rent')->id)->latest('id')->value('dimension1_id'))->toBeNull();
});

it('fills values from the item and the customer on invoices', function () {
    $customer = Customer::factory()->create(['currency_code' => 'PKR', 'dimension1_id' => $this->prod->id]);
    $variant = Item::factory()->finished()->create(['dimension2_id' => $this->gloves->id])->variants()->first();
    DB::transaction(function () use ($variant) {
        $doc = TestDocument::create(['number' => 'TD-'.uniqid(), 'document_date' => '2026-11-01']);
        $lot = app(StockLedger::class)->createLot($variant->id, 'purchased', '10', Carbon::parse('2026-11-01'));
        app(StockLedger::class)->receive(new StockBucket($variant->id, null, StockStatus::AVAILABLE, Location::mainStore()->id, $lot->id), '10', new StockSource($doc, Carbon::parse('2026-11-01')));
    });
    $order = approver(DocumentWorkflow::class)->approve(app(SalesOrders::class)->save(null, ['customer_id' => $customer->id, 'order_date' => '2026-11-01'], [[
        'item_variant_id' => $variant->id, 'description' => '', 'quantity' => '10', 'unit_price' => '100', 'tax_rate' => '', 'due_date' => null]]));
    $d = app(Deliveries::class)->allocate(app(Deliveries::class)->save(null, ['customer_id' => $customer->id, 'delivery_date' => '2026-11-05'], [['sales_order_line_id' => $order->lines()->first()->id, 'quantity' => '10']]));
    app(Packing::class)->addCarton($d, [], [$d->lines()->value('id') => '10']);
    app(Packing::class)->complete($d);
    $d = app(Deliveries::class)->dispatch($d->fresh());
    $inv = app(Invoices::class)->save(null, ['customer_id' => $customer->id, 'invoice_date' => '2026-11-06'], [['delivery_line_id' => $d->lines()->value('id')]]);
    app(Invoices::class)->post(approver(DocumentWorkflow::class)->approve($inv));

    $sales = JournalLine::query()->where('gl_account_id', GlAccount::system('sales')->id)->sole();
    // Product line from the item, department from the customer.
    expect($sales->dimension2_id)->toBe($this->gloves->id)->and($sales->dimension1_id)->toBe($this->prod->id);
});

it('splits profit and loss by dimension so the parts add up to the total', function () {
    $cash = 'money:'.$this->cash->id;
    voucher([['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100000'], ['account' => $cash, 'debit' => '100000']]);
    voucher([['account' => 'gl:'.GlAccount::system('sales')->id, 'credit' => '9000', 'dimension1_id' => $this->prod->id], ['account' => $cash, 'debit' => '9000']]);
    voucher([['account' => 'gl:'.GlAccount::system('rent')->id, 'debit' => '3000', 'dimension1_id' => $this->admin->id], ['account' => 'gl:'.GlAccount::system('utilities')->id, 'debit' => '1000'], ['account' => $cash, 'credit' => '4000']]);

    $report = app(Reports::class)->find('profit-by-dimension');
    $rows = $report->rows(['from' => '2026-11-01', 'to' => '2026-11-30', 'slot' => '1', 'currency' => 'PKR'])->keyBy('value');
    expect($rows['PROD Production']['profit'])->toBe('9000.00')
        ->and($rows['ADMIN Administration']['expense'])->toBe('3000.00')
        ->and($rows['(none)']['profit'])->toBe('-1000.00');
    $total = Decimal::sum($rows->pluck('profit'));
    $pl = (string) JournalLine::query()->join('gl_accounts as a', 'a.id', '=', 'journal_lines.gl_account_id')->whereIn('a.type', ['income', 'cost', 'expense'])
        ->selectRaw('SUM(credit) - SUM(debit) as p')->value('p');
    expect($total)->toBe(Decimal::round($pl))->and($total)->toBe('5000.00');

    $cmp = app(Reports::class)->find('dimension-comparison')->rows(['from' => '2026-11-01', 'to' => '2026-11-30', 'a' => (string) $this->prod->id, 'b' => (string) $this->admin->id, 'currency' => 'PKR'])->keyBy('account');
    expect($cmp['Sales']['a'])->toBe('9000.00')->and($cmp['Rent']['b'])->toBe('-3000.00');
});

it('manages dimensions and values with permissions', function () {
    Livewire::test(DimScreen::class)->set('dims.1.name', 'Cost center')->set('required.1', [GlAccount::system('rent')->id])->call('saveDimensions')->assertHasNoErrors();
    expect($this->dept->fresh()->name)->toBe('Cost center')->and(GlAccount::system('rent')->requires_dimension1)->toBeTrue();
    Livewire::test(DimScreen::class)->call('createValue', 1)->set('value_code', 'PROD')->set('value_name', 'Dup')->call('saveValue')->assertHasErrors(['value_code' => 'unique']);
    Livewire::test(DimScreen::class)->call('createValue', 1)->set('value_code', 'QC')->set('value_name', 'Quality')->call('saveValue')->assertHasNoErrors();

    $this->actingAs(userWith(['dimensions.view']));
    $this->get(route('finance.dimensions'))->assertOk()->assertSee('Quality');
    Livewire::test(DimScreen::class)->call('saveDimensions')->assertForbidden();
    Livewire::test(DimScreen::class)->call('deleteValue', $this->prod->id)->assertForbidden();
});
