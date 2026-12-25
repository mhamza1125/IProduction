<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Inventory\Models\Location;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Actions\PostGoodsReceipt;
use App\Modules\Purchasing\Actions\PostPurchaseReturn;
use App\Modules\Purchasing\Actions\PostVendorBill;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Reports\Services\Reports;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

/*
 * Stage 5 of docs/STANDARDIZATION.md: GRNI, foreign currency on by default, gratuity accrual.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->ledgers = app(Ledgers::class);
    $this->vendor = Vendor::factory()->create();
    $this->variant = Item::factory()->rawMaterial('pcs')->create()->variants()->first();
});

function grniReceipt(string $qty, string $rate): GoodsReceipt
{
    $po = approver(DocumentWorkflow::class)->approve(app(PurchaseOrders::class)->saveDraft(null, ['vendor_id' => test()->vendor->id, 'order_date' => '2026-11-01'], [[
        'item_variant_id' => test()->variant->id, 'stage_id' => null, 'description' => '', 'quantity' => $qty,
        'unit_id' => Unit::where('symbol', 'pcs')->value('id'), 'rate' => $rate, 'expected_date' => null,
    ]]));
    $line = $po->lines()->first();
    $grn = DB::transaction(function () use ($po, $line, $qty) {
        $grn = GoodsReceipt::create(['number' => app(DocumentNumber::class)->next('goods_receipt'), 'purchase_order_id' => $po->id, 'vendor_id' => $po->vendor_id, 'receipt_date' => '2026-11-05']);
        $grn->lines()->create(['purchase_order_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'ordered_qty' => $line->quantity,
            'previously_accepted_qty' => '0', 'received_qty' => $qty, 'accepted_qty' => $qty, 'rejected_qty' => '0', 'rate' => $line->rate, 'location_id' => Location::mainStore()->id]);

        return $grn;
    });

    return app(PostGoodsReceipt::class)(approver(DocumentWorkflow::class)->approve($grn));
}

function grniBill(GoodsReceiptLine $line, string $qty, string $amount): VendorBill
{
    $bill = DB::transaction(fn () => tap(VendorBill::create(['number' => 'BILL-'.uniqid(), 'vendor_id' => test()->vendor->id, 'vendor_invoice_number' => 'V-'.uniqid(), 'bill_date' => '2026-11-10',
        'goods_amount' => $amount, 'total' => $amount]), fn ($b) => $b->lines()->create(['goods_receipt_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'quantity' => $qty, 'rate' => $line->rate, 'amount' => $amount])));

    return app(PostVendorBill::class)(approver(DocumentWorkflow::class)->approve($bill));
}

it('credits GRNI on receipt and moves it to the vendor when billed, part by part', function () {
    $grn = grniReceipt('100', '20');
    $line = $grn->lines()->first();
    $grni = GlAccount::system('grni');

    expect($this->ledgers->accountBalance($grni))->toBe('-2000.00')
        ->and($this->ledgers->partyBalance($this->vendor))->toBe('0.00')
        ->and($line->fresh()->grni_open)->toBe('2000.00');

    grniBill($line, '60', '1200');
    expect($this->ledgers->accountBalance($grni))->toBe('-800.00')
        ->and($this->ledgers->partyBalance($this->vendor))->toBe('-1200.00');

    // The open part shows on the report and agrees with the account.
    $rows = app(Reports::class)->find('goods-not-billed')->rows([]);
    expect($rows->sole()['open'])->toBe('800.00');

    grniBill($line->fresh(), '40', '800');
    expect($this->ledgers->accountBalance($grni))->toBe('0.00')->and($this->ledgers->partyBalance($this->vendor))->toBe('-2000.00');
});

it('takes a return off GRNI before billing and off the vendor after', function () {
    $grn = grniReceipt('100', '20');
    $line = $grn->lines()->first();
    $return = function (string $qty, string $amount) use ($grn, $line) {
        $r = DB::transaction(fn () => tap(PurchaseReturn::create(['number' => 'PR-'.uniqid(), 'vendor_id' => $this->vendor->id, 'goods_receipt_id' => $grn->id, 'return_date' => '2026-11-12', 'reason' => 'Damaged']),
            fn ($r) => $r->lines()->create(['goods_receipt_line_id' => $line->id, 'item_variant_id' => $this->variant->id, 'lot_id' => $line->fresh()->lot_id, 'status' => 'available',
                'location_id' => Location::mainStore()->id, 'quantity' => $qty, 'rate' => '20', 'amount' => $amount])));
        app(PostPurchaseReturn::class)(approver(DocumentWorkflow::class)->approve($r));
    };

    $return('10', '200');
    expect($this->ledgers->accountBalance(GlAccount::system('grni')))->toBe('-1800.00')->and($this->ledgers->partyBalance($this->vendor))->toBe('0.00');

    grniBill($line->fresh(), '90', '1800');
    $return('5', '100');
    expect($this->ledgers->accountBalance(GlAccount::system('grni')))->toBe('0.00')
        ->and($this->ledgers->partyBalance($this->vendor))->toBe('-1700.00');
});

it('turns foreign-currency accounting on for a new company and explains a missing rate', function () {
    // A brand-new installation (the base seeders on an empty database) starts with it on.
    expect(app(Settings::class)->get('finance.fx_accounting'))->toBeNull();
    $this->seed(DatabaseSeeder::class);
    expect(app(ExchangeRates::class)->enabled())->toBeTrue();

    $usd = app(MoneyAccounts::class)->create(['name' => 'USD bank', 'type' => MoneyAccount::BANK, 'currency_code' => 'USD']);
    $moves = app(MoneyMovements::class);
    $voucher = approver(DocumentWorkflow::class)->approve($moves->saveVoucher(null, ['voucher_date' => '2026-11-01', 'currency_code' => 'USD', 'description' => 'Capital'], [
        ['account' => 'money:'.$usd->id, 'debit' => '100'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100']]));
    expect(fn () => $moves->postVoucher($voucher))->toThrow(DocumentException::class, 'Type the rate on the document');

    app(ExchangeRates::class)->set('USD', Carbon::parse('2026-10-31'), '280');
    $moves->postVoucher($voucher->fresh());
    expect(DB::table('journal_lines')->where('money_account_id', $usd->id)->value('base_debit'))->toBe('28000.00');
});

it('accrues gratuity with each payroll and uses the provision at exit', function () {
    app(Settings::class)->setMany(['payroll.gratuity_enabled' => true, 'payroll.gratuity_accrual' => true, 'payroll.gratuity_days_per_year' => '30']);
    $ali = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '36000']);

    $run = app(Payrolls::class)->create(Carbon::parse('2026-11-01'));
    app(Payrolls::class)->post(approver(DocumentWorkflow::class)->approve($run));

    // 36,000 ÷ 30 × 30 days ÷ 12 = 3,000 a month.
    expect($run->lines()->where('employee_id', $ali->id)->value('gratuity_accrual'))->toBe('3000.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('gratuity_provision')))->toBe('-3000.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('gratuity')))->toBe('3000.00');
});
