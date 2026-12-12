<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Services\Settings;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Delivery\Services\Packing;
use App\Modules\Finance\Livewire\ExchangeRates\Index as RatesScreen;
use App\Modules\Finance\Models\FxRevaluation as Revaluation;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\JournalLine;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\FxRevaluation;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Finance\Services\Receipts;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\TestDocument;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->rates = app(ExchangeRates::class);
    $this->rates->set('USD', Carbon::parse('2026-10-01'), '280');
    $this->rates->enable();
    $this->customer = Customer::factory()->create(['name' => 'Hamburg Sports', 'currency_code' => 'USD']);
    $this->usd = app(MoneyAccounts::class)->create(['name' => 'Meezan USD', 'type' => MoneyAccount::BANK, 'currency_code' => 'USD']);
    $this->receipts = app(Receipts::class);
});

/** Base-currency balance of an account (debit +). */
function baseBalance(string $key, ?string $asOf = null): string
{
    return Decimal::round((string) JournalLine::query()->where('gl_account_id', GlAccount::system($key)->id)
        ->when($asOf, fn ($q) => $q->whereDate('line_date', '<=', $asOf))
        ->selectRaw('COALESCE(SUM(COALESCE(base_debit, 0) - COALESCE(base_credit, 0)), 0) as b')->value('b'));
}

/** A posted $total invoice dated 2026-11-06 (rate 280 unless set). */
function fxInvoice(string $total = '1000', array $header = []): Invoice
{
    $variant = Item::factory()->finished()->create()->variants()->first();
    DB::transaction(function () use ($variant) {
        $doc = TestDocument::create(['number' => 'TD-'.uniqid(), 'document_date' => '2026-11-01']);
        $lot = app(StockLedger::class)->createLot($variant->id, 'purchased', '100', Carbon::parse('2026-11-01'));
        app(StockLedger::class)->receive(new StockBucket($variant->id, null, StockStatus::AVAILABLE, Location::mainStore()->id, $lot->id), '10', new StockSource($doc, Carbon::parse('2026-11-01')));
    });
    $order = approver(DocumentWorkflow::class)->approve(app(SalesOrders::class)->save(null, ['customer_id' => test()->customer->id, 'order_date' => '2026-11-01'], [[
        'item_variant_id' => $variant->id, 'description' => '', 'quantity' => '10', 'unit_price' => Decimal::div($total, '10', 4), 'tax_rate' => '', 'due_date' => null]]));
    $d = app(Deliveries::class)->allocate(app(Deliveries::class)->save(null, ['customer_id' => test()->customer->id, 'delivery_date' => '2026-11-05'], [['sales_order_line_id' => $order->lines()->first()->id, 'quantity' => '10']]));
    app(Packing::class)->addCarton($d, [], [$d->lines()->value('id') => '10']);
    app(Packing::class)->complete($d);
    $d = app(Deliveries::class)->dispatch($d->fresh());
    $inv = app(Invoices::class)->save(null, ['customer_id' => test()->customer->id, 'invoice_date' => '2026-11-06'] + $header, [['delivery_line_id' => $d->lines()->value('id')]]);

    return app(Invoices::class)->post(approver(DocumentWorkflow::class)->approve($inv));
}

function fxReceipt(Invoice $invoice, string $amount, string $date): void
{
    $r = app(Receipts::class)->save(null, ['receipt_date' => $date, 'customer_id' => test()->customer->id, 'amount' => $amount, 'money_account_id' => test()->usd->id],
        [], [['type' => $invoice->getMorphClass(), 'id' => $invoice->id, 'amount' => $amount]]);
    app(Receipts::class)->post(approver(DocumentWorkflow::class)->approve($r));
}

it('stores the rate and base amounts on foreign-currency journals', function () {
    $invoice = fxInvoice('1000');
    $journal = DB::table('journals')->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->first();
    expect((string) $journal->exchange_rate)->toBe('280.00000000')
        ->and(baseBalance('accounts_receivable'))->toBe('280000.00')
        ->and(baseBalance('sales'))->toBe('-280000.00');
});

it('realizes an exchange gain when an invoice is paid at a higher rate', function () {
    $invoice = fxInvoice('1000');
    $this->rates->set('USD', Carbon::parse('2026-11-15'), '285');
    fxReceipt($invoice, '1000', '2026-11-20');

    // Bank 285,000; receivable relieved at 280,000; gain 5,000.
    expect(baseBalance('accounts_receivable'))->toBe('0.00')->and(baseBalance('fx_gain_loss'))->toBe('-5000.00');
});

it('realizes a loss on part payments at a lower rate', function () {
    $invoice = fxInvoice('1000');
    $this->rates->set('USD', Carbon::parse('2026-11-15'), '275');
    fxReceipt($invoice, '400', '2026-11-20');

    // 400 × (275 − 280) = −2,000; the open 600 stays at the invoice rate.
    expect(baseBalance('fx_gain_loss'))->toBe('2000.00')->and(baseBalance('accounts_receivable'))->toBe('168000.00')
        ->and($invoice->fresh()->balance())->toBe('600.00');
});

it('revalues open receivables at month end and reverses on the 1st', function () {
    fxInvoice('1000');
    $this->rates->set('USD', Carbon::parse('2026-11-30'), '290');

    [$rev] = app(FxRevaluation::class)->run(Carbon::parse('2026-11-15'));
    expect($rev)->toBeInstanceOf(Revaluation::class)->and($rev->adjustment)->toBe('10000.00')
        ->and(baseBalance('accounts_receivable', '2026-11-30'))->toBe('290000.00')
        ->and(baseBalance('fx_unrealized', '2026-11-30'))->toBe('-10000.00')
        // Reversed on 1 December: back to the booked value.
        ->and(baseBalance('accounts_receivable', '2026-12-01'))->toBe('280000.00')
        ->and(baseBalance('fx_unrealized', '2026-12-01'))->toBe('0.00');

    expect(fn () => app(FxRevaluation::class)->run(Carbon::parse('2026-11-30')))->toThrow(DocumentException::class, 'already revalued');
});

it('realizes the difference when foreign money is converted', function () {
    $invoice = fxInvoice('1000');
    fxReceipt($invoice, '1000', '2026-11-10');          // bank $1,000 at 280
    $this->rates->set('USD', Carbon::parse('2026-11-25'), '285');
    $pkr = MoneyAccount::cashBook();
    $moves = app(MoneyMovements::class);
    $c = $moves->saveConversion(null, ['conversion_date' => '2026-11-26', 'from_account_id' => $this->usd->id, 'from_amount' => '1000', 'to_account_id' => $pkr->id, 'pkr_received' => '290000']);
    $moves->postConversion(approver(DocumentWorkflow::class)->approve($c));

    // Received 290,000 for dollars worth 285,000 that day: 5,000 gain; nothing credited to income twice.
    expect(baseBalance('fx_gain_loss'))->toBe('-5000.00')
        ->and(baseBalance('currency_exchange_clearing'))->toBe('0.00')
        ->and(baseBalance('foreign_receipts_realized'))->toBe('0.00');

    // The base-currency trial balance balances.
    $report = app(Reports::class)->find('trial-balance-base');
    $totals = $report->totals($report->rows(['to' => '2026-12-31']));
    expect($totals['debit'][''])->toBe($totals['credit']['']);
});

it('keeps foreign books without rates when FX accounting is off, and values them when turned on', function () {
    app(Settings::class)->set('finance.fx_accounting', false);
    $invoice = fxInvoice('1000');
    $journal = DB::table('journals')->where('source_type', $invoice->getMorphClass())->first();
    expect($journal->exchange_rate)->toBeNull()->and(baseBalance('accounts_receivable'))->toBe('0.00');

    // Turning on fills earlier journals at the rate on their date; refuses while a rate is missing.
    DB::table('exchange_rates')->delete();
    expect(fn () => $this->rates->enable())->toThrow(DocumentException::class, 'USD on or before 2026-11-06');
    $this->rates->set('USD', Carbon::parse('2026-11-01'), '281');
    $this->rates->enable();
    expect(baseBalance('accounts_receivable'))->toBe('281000.00')->and($this->rates->enabled())->toBeTrue();
});

it('needs permission to choose a rate other than the table rate', function () {
    $this->actingAs(userWith(['invoices.create', 'invoices.edit']));
    expect(fn () => fxInvoice('1000', ['exchange_rate' => '300']))->toThrow(DocumentException::class, 'permission');

    $this->actingAs(admin());
    $invoice = fxInvoice('1000', ['exchange_rate' => '300']);
    expect(baseBalance('accounts_receivable'))->toBe('300000.00')->and($invoice->exchange_rate)->toBe('300.00000000');
});

it('manages and imports rates with permissions', function () {
    $csv = tempnam(sys_get_temp_dir(), 'fx').'.csv';
    file_put_contents($csv, "currency,date,rate\nUSD,2026-12-01,282.5\nEUR,2026-12-01,300\nUSD,not-a-date,1\nXYZ,2026-12-01,5\n");
    Livewire::test(RatesScreen::class)->set('file', UploadedFile::fake()->createWithContent('rates.csv', (string) file_get_contents($csv)))->call('importFile')
        ->assertSet('importErrors', fn ($e) => count($e) === 2);
    expect($this->rates->rateOn('USD', Carbon::parse('2026-12-05')))->toBe('282.50000000')
        ->and($this->rates->rateOn('EUR', Carbon::parse('2026-12-05')))->toBe('300.00000000')
        ->and($this->rates->rateOn('PKR', Carbon::parse('2026-12-05')))->toBe('1');

    Livewire::test(RatesScreen::class)->set('new_currency', 'PKR')->set('rate', '-1')->call('saveRate')->assertHasErrors(['new_currency', 'rate']);
    Livewire::test(RatesScreen::class)->set('new_currency', 'USD')->set('rate_date', '2026-12-10')->set('rate', '283')->call('saveRate')->assertHasNoErrors();

    $this->actingAs(userWith(['exchange_rates.view']));
    $this->get(route('finance.exchange-rates'))->assertOk()->assertSee('283');
    Livewire::test(RatesScreen::class)->set('new_currency', 'USD')->set('rate', '1')->call('saveRate')->assertForbidden();
    Livewire::test(RatesScreen::class)->call('revalue')->assertForbidden();
    Livewire::test(RatesScreen::class)->call('disableFx')->assertForbidden();
    $this->artisan('fx:revalue', ['month' => '2026-11', '--scheduled' => true])->assertSuccessful();
});
