<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockStatus;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Actions\PostGoodsReceipt;
use App\Modules\Purchasing\Actions\PostPurchaseReturn;
use App\Modules\Purchasing\Livewire\Inspections as Screens;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\QualityInspections;
use App\Modules\Reports\Definitions\Purchasing\InspectionRejections;
use App\Modules\Reports\Definitions\Purchasing\PendingInspections;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->vendor = Vendor::factory()->create(['name' => 'Hide House']);
    $this->category = Lookup::query()->create(['type' => 'item_category', 'name' => 'Leather']);
    $this->item = Item::factory()->rawMaterial('pcs')->create(['code' => 'HIDE', 'category_id' => $this->category->id]);
    $this->variant = $this->item->variants()->first();
    $this->stock = app(StockLedger::class);
    $this->qi = app(QualityInspections::class);
    $this->damaged = Lookup::query()->create(['type' => 'rejection_reason', 'name' => 'Holes']);
    $this->colour = Lookup::query()->create(['type' => 'rejection_reason', 'name' => 'Wrong colour']);
});

function qiReceive(string $qty = '100'): GoodsReceipt
{
    $po = app(PurchaseOrders::class)->saveDraft(null, ['vendor_id' => test()->vendor->id, 'order_date' => '2026-05-01'], [[
        'item_variant_id' => test()->variant->id, 'stage_id' => null, 'description' => '', 'quantity' => $qty,
        'unit_id' => Unit::where('symbol', 'pcs')->value('id'), 'rate' => '20', 'expected_date' => null,
    ]]);
    $po = approver(DocumentWorkflow::class)->approve($po);
    $line = $po->lines()->first();
    $grn = DB::transaction(function () use ($po, $line, $qty) {
        $grn = GoodsReceipt::create(['number' => app(DocumentNumber::class)->next('goods_receipt'), 'purchase_order_id' => $po->id, 'vendor_id' => $po->vendor_id, 'receipt_date' => '2026-05-05']);
        $grn->lines()->create([
            'purchase_order_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'ordered_qty' => $line->quantity,
            'previously_accepted_qty' => '0', 'received_qty' => $qty, 'accepted_qty' => $qty, 'rejected_qty' => '0', 'rate' => $line->rate, 'location_id' => Location::mainStore()->id,
        ]);

        return $grn;
    });
    approver(DocumentWorkflow::class)->approve($grn);

    return app(PostGoodsReceipt::class)($grn);
}

function qiQty(string $status): string
{
    return (string) StockBalance::query()->where('item_variant_id', test()->variant->id)->where('status', $status)->sum('quantity');
}

it('receives as available when no inspection is needed', function () {
    qiReceive();
    expect(qiQty(StockStatus::AVAILABLE))->toBe('100.0000')->and(QualityInspection::query()->count())->toBe(0);
});

it('follows the item, else its category', function () {
    expect($this->qi->required($this->item))->toBeFalse();
    $this->qi->configure([$this->category->id], null);
    expect($this->qi->required($this->item->fresh()))->toBeTrue();
    $this->item->update(['inspection_required' => false]);
    expect($this->qi->required($this->item->fresh()))->toBeFalse();
    $other = Item::factory()->rawMaterial('pcs')->create(['inspection_required' => true]);
    expect($this->qi->required($other))->toBeTrue();
});

it('holds goods under inspection, then releases accepted and rejects the rest with a draft return', function () {
    $qc = Location::query()->create(['code' => 'QC', 'name' => 'QC bay', 'type' => Location::STORE]);
    $this->qi->configure([$this->category->id], $qc->id);
    $grn = qiReceive();
    $inspection = QualityInspection::query()->sole();
    expect(qiQty(StockStatus::QUARANTINE))->toBe('100.0000')->and(qiQty(StockStatus::AVAILABLE))->toBe('0')
        ->and($inspection->location_id)->toBe($qc->id)->and($inspection->target_location_id)->toBe(Location::mainStore()->id);

    // Not usable until inspected.
    expect(fn () => DB::transaction(fn () => $this->stock->reserve($inspection->receipt->lines()->first()->orderLine, $this->variant->id, '1')))->toThrow(DocumentException::class);

    expect(fn () => $this->qi->record($inspection, ['inspected_on' => '2026-05-06', 'accepted_qty' => '90', 'rejected_qty' => '5']))->toThrow(DocumentException::class, 'must equal');
    expect(fn () => $this->qi->record($inspection, ['inspected_on' => '2026-05-06', 'accepted_qty' => '90', 'rejected_qty' => '10']))->toThrow(DocumentException::class, 'reason');
    expect(fn () => $this->qi->record($inspection, ['inspected_on' => '2026-05-06', 'sample_size' => '200', 'accepted_qty' => '100', 'rejected_qty' => '0']))->toThrow(DocumentException::class, 'sample');

    $this->qi->record($inspection, ['inspected_on' => '2026-05-06', 'sample_size' => '20', 'accepted_qty' => '90', 'rejected_qty' => '10',
        'rejection_reasons' => [$this->damaged->id, $this->colour->id], 'remarks' => 'Batch 7', 'return' => true]);
    $inspection->refresh();
    expect($inspection->status)->toBe('done')->and($inspection->inspector_id)->toBe(auth()->id())
        ->and(qiQty(StockStatus::QUARANTINE))->toBe('0.0000')->and(qiQty(StockStatus::AVAILABLE))->toBe('90.0000')->and(qiQty(StockStatus::REJECTED))->toBe('10.0000')
        ->and(StockBalance::query()->where('status', StockStatus::AVAILABLE)->value('location_id'))->toBe(Location::mainStore()->id);
    expect(fn () => $this->qi->record($inspection, ['inspected_on' => '2026-05-06', 'accepted_qty' => '100', 'rejected_qty' => '0']))->toThrow(DocumentException::class, 'already');

    // The draft return takes the rejected stock back to the vendor when posted.
    $return = $inspection->purchaseReturn;
    expect($return->status)->toBe('draft')->and($return->total)->toBe('200.00')->and($return->reason)->toContain('Holes');
    app(PostPurchaseReturn::class)(approver(DocumentWorkflow::class)->approve($return));
    expect(qiQty(StockStatus::REJECTED))->toBe('0.0000');
});

it('reports pending inspections and the rejection rate by vendor and item', function () {
    $this->item->update(['inspection_required' => true]);
    qiReceive('50');
    qiReceive('50');
    $rows = collect(app(PendingInspections::class)->rows([]));
    expect($rows)->toHaveCount(2)->and($rows[0]['vendor'])->toBe('Hide House')->and($rows[0]['quantity'])->toBe('50.0000');
    [$a, $b] = QualityInspection::query()->orderBy('id')->get()->all();
    $this->qi->record($a, ['inspected_on' => now()->toDateString(), 'accepted_qty' => '45', 'rejected_qty' => '5', 'rejection_reasons' => [$this->damaged->id]]);
    $this->qi->record($b, ['inspected_on' => now()->toDateString(), 'accepted_qty' => '50', 'rejected_qty' => '0']);
    expect(collect(app(PendingInspections::class)->rows([])))->toHaveCount(0);
    $rate = collect(app(InspectionRejections::class)->rows(['by' => 'vendor', 'from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]));
    expect($rate->sole())->toMatchArray(['name' => 'Hide House', 'inspections' => '2', 'rejected' => '5.0000', 'rate' => '5.00%']);
    expect(collect(app(InspectionRejections::class)->rows(['by' => 'item', 'from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()]))->sole()['name'])->toBe($this->variant->sku);
});

it('records inspections and setup on screen with permissions', function () {
    $this->item->update(['inspection_required' => true]);
    qiReceive('10');
    $inspection = QualityInspection::query()->sole();
    $store = userWith(['quality_inspections.view', 'quality_inspections.create']);
    $this->actingAs($store);
    $this->get(route('purchasing.inspections.index'))->assertOk()->assertSee($inspection->receipt->number);
    Livewire::test(Screens\Index::class)->call('saveSetup')->assertForbidden();
    Livewire::test(Screens\Show::class, ['inspection' => $inspection])->set('accepted_qty', '')->call('record')->assertHasErrors('accepted_qty');
    // Rejecting with a return needs the purchase return permission.
    Livewire::test(Screens\Show::class, ['inspection' => $inspection])->set('accepted_qty', '8')->set('rejected_qty', '2')->set('reasons', [$this->damaged->id])->call('record')->assertForbidden();
    Livewire::test(Screens\Show::class, ['inspection' => $inspection])->set('accepted_qty', '8')->set('rejected_qty', '2')->set('reasons', [$this->damaged->id])
        ->set('create_return', false)->call('record')->assertHasNoErrors();
    expect($inspection->fresh()->status)->toBe('done')->and($inspection->fresh()->purchase_return_id)->toBeNull();

    $this->actingAs(admin());
    Livewire::test(Screens\Index::class)->set('categories', [$this->category->id])->call('saveSetup')->assertHasNoErrors();
    expect($this->qi->categories())->toBe([$this->category->id]);
    $this->actingAs(userWith([]))->get(route('purchasing.inspections.index'))->assertForbidden();
});
