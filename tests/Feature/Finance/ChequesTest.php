<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Delivery\Services\Packing;
use App\Modules\Finance\Actions\PostPayment;
use App\Modules\Finance\Livewire\Cheques\Index as ChequesScreen;
use App\Modules\Finance\Models\Cheque;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Notifications\ChequesDue;
use App\Modules\Finance\Services\Cheques;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Finance\Services\Receipts;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockStatus;
use App\Modules\Inventory\Services\StockBucket;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Inventory\Services\StockSource;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Vendor;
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
    $this->ledgers = app(Ledgers::class);
    $this->cheques = app(Cheques::class);
    $this->receipts = app(Receipts::class);
    $this->bank = app(MoneyAccounts::class)->create(['name' => 'Meezan PKR', 'type' => MoneyAccount::BANK, 'currency_code' => base_currency()]);
    $this->customer = Customer::factory()->create(['name' => 'Lahore Sports', 'currency_code' => base_currency()]);
});

/** A posted invoice of $total for the test customer. */
function chequeInvoice(string $total = '100000'): Invoice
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
    $inv = app(Invoices::class)->save(null, ['customer_id' => test()->customer->id, 'invoice_date' => '2026-11-06'], [['delivery_line_id' => $d->lines()->value('id')]]);

    return app(Invoices::class)->post(approver(DocumentWorkflow::class)->approve($inv));
}

function chequeReceipt(Invoice $invoice, array $header): Receipt
{
    $r = app(Receipts::class)->save(null, $header + ['receipt_date' => '2026-11-20', 'customer_id' => test()->customer->id, 'amount' => (string) $invoice->total],
        [], [['type' => $invoice->getMorphClass(), 'id' => $invoice->id, 'amount' => (string) $invoice->total]]);

    return app(Receipts::class)->post(approver(DocumentWorkflow::class)->approve($r));
}

it('keeps a post-dated cheque in hand, then moves it to the bank when it clears', function () {
    Illuminate\Support\Carbon::setTestNow('2026-11-15 10:00:00');   // its dates and numbers are from late 2026
    $invoice = chequeInvoice();
    chequeReceipt($invoice, ['cheque_no' => '00123', 'cheque_bank' => 'HBL', 'cheque_date' => '2026-12-31', 'cheque_in_hand' => true, 'money_account_id' => null]);

    $cheque = Cheque::query()->sole();
    $inHand = $this->cheques->inHandAccount(base_currency());
    expect($cheque->status)->toBe('in_hand')->and($cheque->direction)->toBe('received')->and($cheque->amount)->toBe('100000.00')
        ->and($cheque->isPostDated())->toBeTrue()
        ->and($this->ledgers->moneyBalance($inHand))->toBe('100000.00')->and($this->ledgers->moneyBalance($this->bank))->toBe('0.00')
        ->and($invoice->fresh()->balance())->toBe('0.00'); // the customer is credited when the cheque is received

    $this->cheques->deposit($cheque, $this->bank, Carbon::parse('2026-12-31'));
    expect($this->ledgers->moneyBalance($this->bank))->toBe('0.00'); // not cleared yet
    $this->cheques->clear($cheque->fresh(), Carbon::parse('2027-01-02'));

    expect($cheque->fresh()->status)->toBe('cleared')->and($this->ledgers->moneyBalance($inHand))->toBe('0.00')
        ->and($this->ledgers->moneyBalance($this->bank))->toBe('100000.00');
});

it('reverses the receipt and re-opens the invoice when a cheque bounces, with bank charges', function () {
    $invoice = chequeInvoice();
    $receipt = chequeReceipt($invoice, ['cheque_no' => '00777', 'cheque_bank' => 'MCB', 'cheque_in_hand' => true, 'money_account_id' => null]);
    $cheque = Cheque::query()->sole();
    $this->cheques->deposit($cheque, $this->bank, Carbon::parse('2026-11-21'));
    expect($this->ledgers->partyBalance($this->customer))->toBe('0.00');

    $this->cheques->bounce($cheque->fresh(), Carbon::parse('2026-11-23'), 'Insufficient funds', '500', $this->bank);

    expect($cheque->fresh()->status)->toBe('bounced')->and($cheque->fresh()->reversal_journal_id)->not->toBeNull()
        ->and($this->ledgers->partyBalance($this->customer))->toBe('100000.00') // owed again
        ->and($invoice->fresh()->balance())->toBe('100000.00')
        ->and($receipt->fresh()->status)->toBe('reversed')->and($receipt->fresh()->allocated_amount)->toBe('0.00')
        ->and($this->ledgers->moneyBalance($this->cheques->inHandAccount(base_currency())))->toBe('0.00')
        ->and($this->ledgers->moneyBalance($this->bank))->toBe('-500.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('bank_charges')))->toBe('500.00');

    expect(fn () => $this->cheques->clear($cheque->fresh(), Carbon::parse('2026-11-24')))->toThrow(DocumentException::class, 'bounced');
});

it('returns an undeposited cheque to the customer, and a receipt straight to the bank starts as deposited', function () {
    $invoice = chequeInvoice('50000');
    chequeReceipt($invoice, ['cheque_no' => 'A1', 'cheque_in_hand' => true, 'money_account_id' => null]);
    $this->cheques->returnToCustomer(Cheque::query()->sole(), Carbon::parse('2026-11-22'), 'Wrong amount');
    expect($invoice->fresh()->balance())->toBe('50000.00');

    $second = chequeInvoice('20000');
    chequeReceipt($second, ['cheque_no' => 'B2', 'money_account_id' => $this->bank->id]);
    $direct = Cheque::query()->where('cheque_no', 'B2')->sole();
    expect($direct->status)->toBe('deposited')->and($this->ledgers->moneyBalance($this->bank))->toBe('20000.00');
    $this->cheques->clear($direct, Carbon::parse('2026-11-25'));
    expect($direct->fresh()->status)->toBe('cleared')->and($direct->fresh()->clearing_journal_id)->toBeNull()
        ->and($this->ledgers->moneyBalance($this->bank))->toBe('20000.00');
});

it('tracks issued cheques and reverses the payment when one is cancelled', function () {
    $moves = app(MoneyMovements::class);
    $moves->postVoucher(approver(DocumentWorkflow::class)->approve($moves->saveVoucher(null, ['voucher_date' => '2026-11-01', 'description' => 'Float'], [
        ['account' => 'money:'.$this->bank->id, 'debit' => '100000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '100000']])));
    $vendor = Vendor::factory()->create();
    $bill = $moves->postExpense(approver(DocumentWorkflow::class)->approve($moves->saveExpense(null, ['expense_date' => '2026-11-05', 'expense_account_id' => GlAccount::system('utilities')->id, 'vendor_id' => $vendor->id, 'amount' => '25000'])));
    $payment = Payment::query()->create(['number' => 'PAY-T-1', 'payment_date' => '2026-11-06', 'payee_kind' => 'vendor', 'payee_type' => $vendor->getMorphClass(), 'payee_id' => $vendor->id,
        'money_account_id' => $this->bank->id, 'amount' => '25000', 'cheque_no' => '9001', 'cheque_date' => now()->addMonth()->toDateString()]); // post-dated: after today
    app(PostPayment::class)(approver(DocumentWorkflow::class)->approve($payment), [['allocatable' => $bill, 'amount' => '25000']]);

    $cheque = Cheque::query()->sole();
    expect($cheque->direction)->toBe('issued')->and($cheque->status)->toBe('issued')->and($cheque->isPostDated())->toBeTrue()
        ->and(Expense::query()->find($bill->id)->payableBalance())->toBe('0.00');

    $this->cheques->cancel($cheque, Carbon::parse('2026-11-10'), 'Stop payment: wrong payee');
    expect($cheque->fresh()->status)->toBe('cancelled')->and(Expense::query()->find($bill->id)->payableBalance())->toBe('25000.00')
        ->and($this->ledgers->partyBalance($vendor))->toBe('-25000.00')->and($this->ledgers->moneyBalance($this->bank))->toBe('100000.00')
        ->and($payment->fresh()->status)->toBe('reversed');
});

it('refuses duplicates, in-hand misuse and actions out of order', function () {
    $invoice = chequeInvoice('10000');
    chequeReceipt($invoice, ['cheque_no' => 'D1', 'cheque_bank' => 'UBL', 'cheque_in_hand' => true, 'money_account_id' => null]);
    $second = chequeInvoice('10000');
    expect(fn () => chequeReceipt($second, ['cheque_no' => 'D1', 'cheque_bank' => 'UBL', 'cheque_in_hand' => true, 'money_account_id' => null]))
        ->toThrow(DocumentException::class, 'already registered');

    $inHand = $this->cheques->inHandAccount(base_currency());
    expect(fn () => $this->receipts->save(null, ['receipt_date' => '2026-11-20', 'customer_id' => $this->customer->id, 'amount' => '1', 'money_account_id' => $inHand->id], [], []))
        ->toThrow(DocumentException::class, 'cheque number')
        ->and(fn () => $this->cheques->deposit(Cheque::query()->sole(), $inHand, Carbon::parse('2026-11-21')))->toThrow(DocumentException::class, 'bank');
    expect(fn () => $this->cheques->cancel(Cheque::query()->sole(), Carbon::parse('2026-11-21'), 'x'))->toThrow(DocumentException::class, 'Only issued');
});

it('runs the cheque screen with permissions and sends due reminders', function () {
    $invoice = chequeInvoice('10000');
    chequeReceipt($invoice, ['cheque_no' => 'S1', 'cheque_date' => now()->addDays(2)->toDateString(), 'cheque_in_hand' => true, 'money_account_id' => null]);
    $cheque = Cheque::query()->sole();

    $this->get(route('finance.cheques.index'))->assertOk()->assertSee('S1')->assertSee(__('post-dated'));
    Livewire::test(ChequesScreen::class)->call('start', 'deposit', $cheque->id)->set('bank_id', $this->bank->id)->call('confirm')->assertHasNoErrors();
    expect($cheque->fresh()->status)->toBe('deposited');
    Livewire::test(ChequesScreen::class)->call('start', 'bounce', $cheque->id)->set('reason', '')->call('confirm')->assertHasErrors('reason');

    $this->artisan('cheques:remind')->assertSuccessful();
    expect(admin()->exists)->toBeTrue()
        ->and(DB::table('notifications')->where('type', ChequesDue::class)->exists())->toBeTrue();

    $viewer = userWith(['cheques.view']);
    $this->actingAs($viewer)->get(route('finance.cheques.index'))->assertOk();
    Livewire::actingAs($viewer)->test(ChequesScreen::class)->call('start', 'clear', $cheque->id)->assertForbidden();
    $this->actingAs(userWith([]))->get(route('finance.cheques.index'))->assertForbidden();
});
