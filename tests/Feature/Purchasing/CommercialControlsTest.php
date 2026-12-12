<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Services\Settings;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Livewire\Customers\Form as CustomerForm;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Livewire\DebitNotes\Form as DebitNoteForm;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Services\DebitNotes;
use App\Modules\Sales\Livewire\Orders\Show as OrderShow;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CreditControl;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->ledgers = app(Ledgers::class);
    $this->vendor = Vendor::factory()->create(['name' => 'Leather Co']);
    $this->customer = Customer::factory()->create(['name' => 'Retail Buyer', 'currency_code' => 'PKR', 'credit_limit' => '10000']);
    $this->variant = Item::factory()->finished()->create()->variants()->first();
});

/** A posted bill of $total with input tax of $tax (posted directly: the debit note only needs its balance). */
function postedBill(string $total = '1180', ?int $taxGroupId = null): VendorBill
{
    return DB::transaction(fn () => tap(VendorBill::create(['number' => 'BILL-'.uniqid(), 'vendor_id' => test()->vendor->id, 'vendor_invoice_number' => 'V-'.uniqid(),
        'bill_date' => '2026-11-06', 'goods_amount' => '1000', 'tax_group_id' => $taxGroupId, 'tax_amount' => '180', 'total' => $total]))
        ->forceFill(['status' => 'posted', 'posted_at' => now(), 'approved_at' => now()])->saveQuietly() ? VendorBill::query()->latest('id')->first() : null);
}

function order(string $amount): SalesOrder
{
    return app(SalesOrders::class)->save(null, ['customer_id' => test()->customer->id, 'order_date' => '2026-11-01'], [[
        'item_variant_id' => test()->variant->id, 'description' => '', 'quantity' => '10', 'unit_price' => (string) ((float) $amount / 10), 'tax_rate' => '', 'due_date' => null]]);
}

function creditMode(string $mode): void
{
    app(Settings::class)->setMany(['credit.mode' => $mode, 'credit.overdue_days' => 30]);
}

it('posts a debit note against a bill: payable down, input tax reversed, bill balance reduced', function () {
    $input = TaxCode::query()->create(['code' => 'GST-IN', 'name' => 'Input tax', 'type' => 'input', 'rate' => '18']);
    $group = TaxGroup::query()->create(['code' => 'IN18', 'name' => 'Input 18%']);
    $group->codes()->attach($input->id, ['sort_order' => 0]);
    $bill = postedBill('1180', $group->id);

    $note = app(DebitNotes::class)->save(null, ['vendor_id' => $this->vendor->id, 'vendor_bill_id' => $bill->id, 'note_date' => '2026-11-10', 'reason' => 'Price difference'],
        [['description' => '10 pieces overcharged', 'amount' => '100', 'tax_group_id' => $group->id]]);
    expect($note->subtotal)->toBe('100.00')->and($note->tax_total)->toBe('18.00')->and($note->total)->toBe('118.00');
    app(DebitNotes::class)->post(approver(DocumentWorkflow::class)->approve($note));

    expect($this->ledgers->partyBalance($this->vendor))->toBe('118.00')       // the debit side of the vendor's account
        ->and($this->ledgers->accountBalance(GlAccount::system('purchase_returns')))->toBe('-100.00')
        ->and($this->ledgers->accountBalance(GlAccount::system('taxes_payable')))->toBe('-18.00')
        ->and($bill->fresh()->balance())->toBe('1062.00')
        ->and($note->fresh()->applied_amount)->toBe('118.00')->and($note->fresh()->unapplied())->toBe('0.00');
});

it('keeps an unlinked debit note as vendor credit, applies it to a bill later or takes a refund', function () {
    $note = app(DebitNotes::class)->post(approver(DocumentWorkflow::class)->approve(app(DebitNotes::class)->save(null,
        ['vendor_id' => $this->vendor->id, 'note_date' => '2026-11-10', 'reason' => 'Damaged goods claim'], [['description' => 'Claim', 'amount' => '500']])));
    $bill = postedBill('1180');

    app(DebitNotes::class)->apply($note, $bill, '300');
    expect($bill->fresh()->balance())->toBe('880.00')->and($note->fresh()->unapplied())->toBe('200.00');
    expect(fn () => app(DebitNotes::class)->apply($note->fresh(), $bill, '250'))->toThrow(DocumentException::class, 'Up to 200.00');

    $cash = MoneyAccount::cashBook();
    app(DebitNotes::class)->refund($note->fresh(), $cash, '200', Carbon::parse('2026-11-20'));
    expect($note->fresh()->unapplied())->toBe('0.00')->and($this->ledgers->moneyBalance($cash))->toBe('200.00');
});

it('validates debit notes and their screens with permissions', function () {
    expect(fn () => app(DebitNotes::class)->save(null, ['vendor_id' => $this->vendor->id, 'note_date' => '2026-11-10', 'reason' => ''], [['description' => 'x', 'amount' => '1']]))->toThrow(DocumentException::class, 'reason')
        ->and(fn () => app(DebitNotes::class)->save(null, ['vendor_id' => $this->vendor->id, 'note_date' => '2026-11-10', 'reason' => 'x'], [['description' => 'x', 'amount' => '0']]))->toThrow(DocumentException::class, 'amount');
    $other = Vendor::factory()->create();
    $bill = postedBill();
    expect(fn () => app(DebitNotes::class)->save(null, ['vendor_id' => $other->id, 'vendor_bill_id' => $bill->id, 'note_date' => '2026-11-10', 'reason' => 'x'], [['description' => 'x', 'amount' => '5']]))->toThrow(DocumentException::class, 'posted bill of this vendor');

    Livewire::test(DebitNoteForm::class)->set('vendor_id', $this->vendor->id)->set('reason', 'Short supply')->set('lines.0.description', 'Short 5')->set('lines.0.amount', '50')
        ->call('save')->assertHasNoErrors()->assertRedirect();
    $this->actingAs(userWith(['debit_notes.view']));
    $this->get(route('purchasing.debit-notes.index'))->assertOk()->assertSee('Short supply');
    Livewire::test(DebitNoteForm::class)->set('vendor_id', $this->vendor->id)->set('reason', 'x')->call('save')->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('purchasing.debit-notes.index'))->assertForbidden();
});

it('blocks approving an order over the credit limit in block mode', function () {
    creditMode('block');
    $order = order('12000');
    expect(fn () => approver(DocumentWorkflow::class)->approve($order))->toThrow(DocumentException::class, 'credit limit');
    expect($order->fresh()->status)->toBe('draft');

    $small = order('8000');
    expect(approver(DocumentWorkflow::class)->approve($small)->status)->toBe('approved');
    // The open order now counts: another 3,000 is over the limit.
    expect(fn () => approver(DocumentWorkflow::class)->approve(order('3000')))->toThrow(DocumentException::class, 'credit limit');
});

it('only warns in warn mode, and logs the warning', function () {
    creditMode('warn');
    $order = approver(DocumentWorkflow::class)->approve(order('12000'));
    expect($order->status)->toBe('approved')->and(app(CreditControl::class)->warnings)->not->toBeEmpty()
        ->and(Activity::query()->where('log_name', 'credit')->where('event', 'warning')->exists())->toBeTrue();
});

it('requires the override permission and a reason in override mode, and logs it', function () {
    creditMode('override');
    $order = order('12000');
    expect(fn () => approver(DocumentWorkflow::class)->approve($order))->toThrow(DocumentException::class, 'override');

    // From the order screen, as a second user who may approve.
    $this->actingAs(userWith(['sales_orders.view', 'sales_orders.approve']));
    Livewire::test(OrderShow::class, ['order' => $order])->set('reason', 'Owner agreed')->call('approveWithCreditOverride')->assertForbidden();
    $this->actingAs(userWith(['sales_orders.view', 'sales_orders.approve', 'credit.override']));
    Livewire::test(OrderShow::class, ['order' => $order])->call('approveWithCreditOverride')->assertHasErrors('reason');
    Livewire::test(OrderShow::class, ['order' => $order])->set('reason', 'Owner agreed, LC opened')->call('approveWithCreditOverride');
    expect($order->fresh()->status)->toBe('approved')
        ->and(Activity::query()->where('log_name', 'credit')->where('event', 'override')->value('properties')['reason'] ?? null)->toBe('Owner agreed, LC opened');
});

it('puts a customer with overdue invoices on hold, also on delivery', function () {
    creditMode('off');
    $order = approver(DocumentWorkflow::class)->approve(order('1000'));
    DB::table('invoices')->insert(['number' => 'INV-OLD', 'customer_id' => $this->customer->id, 'currency_code' => 'PKR', 'invoice_date' => '2026-08-01', 'due_date' => '2026-08-31',
        'status' => 'posted', 'posted_at' => now(), 'total' => '500', 'subtotal' => '500', 'created_at' => now(), 'updated_at' => now()]);
    $status = app(CreditControl::class)->status($this->customer);
    expect($status['overdue'])->toBe(1)->and($status['hold'])->toBeTrue()->and($status['owed'])->toBe('0.00');

    creditMode('block');
    $delivery = app(Deliveries::class)->save(null, ['customer_id' => $this->customer->id, 'delivery_date' => '2026-11-10'], [['sales_order_line_id' => $order->lines()->first()->id, 'quantity' => '10']]);
    expect(fn () => app(Deliveries::class)->allocate($delivery))->toThrow(DocumentException::class, 'overdue');
    $this->get(route('people.customers.show', $this->customer))->assertSee('overdue');
});

it('sets the credit limit and days to pay on the customer', function () {
    Livewire::test(CustomerForm::class, ['customer' => $this->customer])->set('credit_limit', '-5')->call('save')->assertHasErrors('credit_limit');
    Livewire::test(CustomerForm::class, ['customer' => $this->customer])->set('credit_limit', '25000')->set('payment_days', '30')->call('save')->assertHasNoErrors();
    expect($this->customer->fresh()->credit_limit)->toBe('25000.00')->and($this->customer->fresh()->payment_days)->toBe(30);
});
