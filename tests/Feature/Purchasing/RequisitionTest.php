<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\ApprovalLevel;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Unit;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Livewire\Orders\Form as OrderForm;
use App\Modules\Purchasing\Livewire\Requisitions as Screens;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseRequisition;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\PurchaseRequisitions;
use App\Modules\Reports\Definitions\Purchasing\OpenRequisitions;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->reqs = app(PurchaseRequisitions::class);
    $this->vendorA = Vendor::factory()->create(['name' => 'Alpha Supplies']);
    $this->vendorB = Vendor::factory()->create(['name' => 'Beta Traders']);
    $this->leather = Item::factory()->rawMaterial('pcs')->create(['code' => 'LEATHER'])->variants()->first();
    $this->thread = Item::factory()->rawMaterial('pcs')->create(['code' => 'THREAD'])->variants()->first();
    $this->pcs = Unit::where('symbol', 'pcs')->value('id');
    $this->dept = Lookup::query()->create(['type' => 'department', 'name' => 'Stitching']);
});

function makeRequisition(array $lines = [], array $header = []): PurchaseRequisition
{
    return app(PurchaseRequisitions::class)->saveDraft(null, $header + ['requisition_date' => '2026-04-01', 'required_date' => '2026-04-20', 'department_id' => test()->dept->id, 'reason' => 'Order for May'], $lines ?: [
        ['item_variant_id' => test()->leather->id, 'quantity' => '100', 'unit_id' => test()->pcs, 'estimated_rate' => '50', 'preferred_vendor_id' => test()->vendorA->id],
        ['item_variant_id' => test()->thread->id, 'quantity' => '40', 'unit_id' => test()->pcs, 'estimated_rate' => '10', 'preferred_vendor_id' => test()->vendorB->id],
    ]);
}

it('saves a draft with an estimated total and goes through approval with separation of duties', function () {
    $req = makeRequisition();
    expect($req->number)->toStartWith('REQ-')->and($req->estimated_total)->toBe('5400.00')->and($req->lines)->toHaveCount(2)
        ->and($req->created_by)->toBe(auth()->id());
    expect(fn () => app(DocumentWorkflow::class)->approve($req))->toThrow(DocumentException::class, 'another user must approve');
    $req = approver(DocumentWorkflow::class)->approve($req);
    expect($req->status)->toBe('approved');
    expect(fn () => $this->reqs->saveDraft($req, ['requisition_date' => '2026-04-01', 'reason' => 'x'], [['item_variant_id' => $this->leather->id, 'quantity' => '1', 'unit_id' => $this->pcs]]))
        ->toThrow(DocumentException::class, 'not a draft');
});

it('uses approval limits on the estimated total', function () {
    ApprovalLevel::query()->create(['document_type' => 'purchase_requisition', 'min_amount' => '5000', 'permission' => 'high_value_documents.approve', 'label' => 'Director']);
    app(ApprovalLimits::class)->forgetCache();
    $req = makeRequisition();
    expect(app(ApprovalLimits::class)->steps($req))->toHaveCount(2);
});

it('rejects a draft with a reason, never by its creator', function () {
    $req = makeRequisition();
    expect(fn () => $this->reqs->reject($req, 'No budget'))->toThrow(DocumentException::class, 'another user');
    expect(fn () => approver(PurchaseRequisitions::class)->reject($req, ''))->toThrow(DocumentException::class, 'reason');
    approver(PurchaseRequisitions::class)->reject($req, 'No budget');
    expect($req->fresh()->status)->toBe('rejected')->and($req->fresh()->cancel_reason)->toBe('No budget');
    expect(fn () => approver(DocumentWorkflow::class)->approve($req->fresh()))->toThrow(DocumentException::class);
});

it('converts approved lines into one purchase order per vendor, keeping the link', function () {
    $req = approver(DocumentWorkflow::class)->approve(makeRequisition());
    [$l1, $l2] = $req->lines->all();
    expect(fn () => $this->reqs->convert([['line_id' => $l1->id, 'vendor_id' => $this->vendorA->id, 'quantity' => '101', 'rate' => '50']], '2026-04-02'))
        ->toThrow(DocumentException::class);

    $orders = $this->reqs->convert([
        ['line_id' => $l1->id, 'vendor_id' => $this->vendorA->id, 'quantity' => '60', 'rate' => '48'],
        ['line_id' => $l2->id, 'vendor_id' => $this->vendorB->id, 'quantity' => '40', 'rate' => '9.5'],
    ], '2026-04-02');
    expect($orders)->toHaveCount(2)
        ->and($orders->map(fn ($o) => $o->vendor_id)->all())->toBe([$this->vendorA->id, $this->vendorB->id])
        ->and($orders[0]->lines()->sole()->requisition_line_id)->toBe($l1->id)
        ->and($orders[0]->lines()->sole()->expected_date->format('Y-m-d'))->toBe('2026-04-20')
        ->and($orders[0]->total)->toBe('2880.00');
    $req->refresh();
    expect($req->status)->toBe('partly_ordered')->and($l1->fresh()->ordered_qty)->toBe('60.0000')->and($l1->fresh()->remaining())->toBe('40.0000');

    // The rest of line 1 from vendor B: now fully ordered.
    $this->reqs->convert([['line_id' => $l1->id, 'vendor_id' => $this->vendorB->id, 'quantity' => '40', 'rate' => '49']], '2026-04-03');
    expect($req->fresh()->status)->toBe('ordered')->and($this->reqs->openLines()->count())->toBe(0);

    // Cancelling a PO re-opens what it ordered; editing a draft PO keeps the link.
    app(PurchaseOrders::class)->cancel($orders[1], 'Vendor out of stock');
    expect($req->fresh()->status)->toBe('partly_ordered')->and($l2->fresh()->ordered_qty)->toBe('0.0000');
    Livewire::test(OrderForm::class, ['order' => $orders[0]])->set('lines.0.quantity', '50')->call('save')->assertHasNoErrors();
    expect($orders[0]->lines()->sole()->requisition_line_id)->toBe($l1->id)->and($l1->fresh()->ordered_qty)->toBe('90.0000');
});

it('closes what is no longer needed', function () {
    $req = approver(DocumentWorkflow::class)->approve(makeRequisition());
    $this->reqs->convert([['line_id' => $req->lines[0]->id, 'vendor_id' => $this->vendorA->id, 'quantity' => '100', 'rate' => '50']], '2026-04-02');
    $this->reqs->close($req->fresh(), 'Thread from stock');
    $req->refresh();
    expect($req->status)->toBe('closed')->and($req->lines[1]->closed_qty)->toBe('40.0000')->and($req->lines[1]->remaining())->toBe('0.0000');
    expect(fn () => $this->reqs->close($req, 'again'))->toThrow(DocumentException::class);
});

it('lists open requisitions with who raised them', function () {
    $req = makeRequisition();
    $rows = collect(app(OpenRequisitions::class)->rows([]));
    expect($rows)->toHaveCount(2)->and($rows[0]['raised_by'])->toBe(auth()->user()->name)->and($rows[0]['department'])->toBe('Stitching')
        ->and($rows[0]['status'])->toBe('Waiting for approval');
    approver(DocumentWorkflow::class)->approve($req);
    expect(collect(app(OpenRequisitions::class)->rows(['stage' => 'to_order'])))->toHaveCount(2)
        ->and(collect(app(OpenRequisitions::class)->rows(['stage' => 'waiting'])))->toHaveCount(0);
});

it('works through the screens with permissions', function () {
    $store = userWith(['purchase_requisitions.view', 'purchase_requisitions.create', 'purchase_requisitions.edit']);
    $this->actingAs($store);
    Livewire::test(Screens\Form::class)->set('reason', 'Glue for line 2')->set('lines.0.item_variant_id', $this->leather->id)->set('lines.0.quantity', '5')
        ->set('lines.0.estimated_rate', '999')->call('save')->assertHasNoErrors();
    $req = PurchaseRequisition::query()->sole();
    expect($req->lines[0]->unit_id)->toBe($this->pcs)->and($req->lines[0]->estimated_rate)->toBeNull(); // no cost.view
    Livewire::test(Screens\Form::class)->set('reason', '')->set('lines.0.quantity', '-1')->call('save')->assertHasErrors(['reason', 'lines.0.quantity', 'lines.0.item_variant_id']);
    $this->get(route('purchasing.requisitions.show', $req))->assertOk()->assertSee($req->number);
    $this->get(route('purchasing.requisitions.order'))->assertForbidden();
    Livewire::test(Screens\Show::class, ['requisition' => $req])->call('reject')->assertForbidden();

    $buyer = userWith(['purchase_requisitions.view', 'purchase_requisitions.approve', 'purchase_requisitions.cancel', 'purchase_orders.create', 'purchase_orders.view']);
    $this->actingAs($buyer);
    $this->get(route('purchasing.requisitions.index'))->assertOk()->assertSee($req->number);
    Livewire::test(Screens\Show::class, ['requisition' => $req])->call('approveDocument');
    expect($req->fresh()->status)->toBe('approved');
    Livewire::test(Screens\Order::class)->set("rows.{$req->lines[0]->id}.pick", true)->set("rows.{$req->lines[0]->id}.rate", '')->call('createOrders')
        ->assertHasErrors(["rows.{$req->lines[0]->id}.vendor_id", "rows.{$req->lines[0]->id}.rate"]);
    Livewire::test(Screens\Order::class)->set("rows.{$req->lines[0]->id}.pick", true)->set("rows.{$req->lines[0]->id}.vendor_id", $this->vendorA->id)
        ->set("rows.{$req->lines[0]->id}.rate", '12')->call('createOrders')->assertHasNoErrors()->assertRedirect();
    expect(PurchaseOrder::query()->sole()->lines()->sole()->requisition_line_id)->toBe($req->lines[0]->id)->and($req->fresh()->status)->toBe('ordered');
});
