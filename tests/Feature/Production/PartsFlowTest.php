<?php

use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Models\PtcTransaction;
use App\Modules\Production\Services\Ptcs;
use App\Modules\Production\Services\PtcTransactions;
use App\Modules\Production\Services\Worker;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;

// Way A: parts (palm, finger…) are their own items in sizes; the glove's material list takes
// the part of its own size without a choice per size, and each stage issue prints a hand-over slip.
beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $size = Attribute::create(['name' => 'Size']);
    $this->sizes = collect(['10oz', '12oz'])->map(fn ($v, $i) => $size->values()->create(['value' => $v, 'sort_order' => $i]));
    $make = fn (string $code, string $type) => tap(Item::factory()->{$type}()->create(['code' => $code]), fn ($i) => app(VariantGenerator::class)->generate($i, [$size->id => $this->sizes->pluck('id')->all()]));
    $this->glove = $make('GLV', 'finished');
    $this->palm = $make('PALM', 'finished');
    $this->palm->update(['type' => Item::SEMI_FINISHED, 'can_sell' => false]);
    $this->thread = Item::factory()->rawMaterial('m')->create(['code' => 'THR']);   // one variant: used as is
    $bom = app(BomService::class)->newVersion($this->glove);
    $bom->lines()->create(['component_item_id' => $this->palm->id, 'quantity' => '1', 'unit_id' => $this->palm->stock_unit_id, 'wastage_percent' => 0]);
    $bom->lines()->create(['component_item_id' => $this->thread->id, 'quantity' => '2', 'unit_id' => Unit::where('symbol', 'm')->value('id'), 'wastage_percent' => 0]);
    approver(BomService::class)->approve($bom);
});

it('takes the part of the same size as the glove', function () {
    foreach (['10oz', '12oz'] as $s) {
        $rows = collect(app(BomExplosion::class)->explode($this->glove->variants()->where('label', $s)->sole(), '100', false));
        expect($rows->first(fn ($r) => $r['variant']->item_id === $this->palm->id)['variant']->label)->toBe($s)
            ->and($rows->first(fn ($r) => $r['variant']->item_id === $this->thread->id)['quantity'])->toBe('200.0000');
    }
});

it('still asks for a choice when the part has no matching size', function () {
    $other = Attribute::create(['name' => 'Colour']);
    $colours = collect(['Red', 'Blue'])->map(fn ($v) => $other->values()->create(['value' => $v]));
    $lace = tap(Item::factory()->rawMaterial('pcs')->create(['code' => 'LACE']), fn ($i) => app(VariantGenerator::class)->generate($i, [$other->id => $colours->pluck('id')->all()]));
    $bom = app(BomService::class)->newVersion($this->glove);
    $bom->lines()->create(['component_item_id' => $lace->id, 'quantity' => '1', 'unit_id' => $lace->stock_unit_id, 'wastage_percent' => 0]);
    approver(BomService::class)->approve($bom);

    expect(fn () => app(BomExplosion::class)->explode($this->glove->variants()->first(), '1', false))->toThrow(DocumentException::class, 'LACE');
});

it('prints a hand-over slip for a stage issue', function () {
    $cut = Stage::query()->firstOrCreate(['name' => 'Cutting'], ['sort_order' => 1]);
    $emb = Stage::query()->firstOrCreate(['name' => 'Embossing'], ['sort_order' => 2]);
    $route = ProductionRoute::create(['item_id' => $this->palm->id, 'name' => 'Palm', 'is_default' => true]);
    $route->stages()->create(['stage_id' => $cut->id, 'sequence' => 1]);
    $route->stages()->create(['stage_id' => $emb->id, 'sequence' => 2]);
    $leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEA']);
    $pbom = app(BomService::class)->newVersion($this->palm);
    $pbom->lines()->create(['component_item_id' => $leather->id, 'quantity' => '0.12', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => 0]);
    approver(BomService::class)->approve($pbom);

    $ptc = approver(Ptcs::class)->approve(app(Ptcs::class)->save(null, ['item_variant_id' => $this->palm->variants()->where('label', '12oz')->sole()->id, 'planned_qty' => '100', 'route_id' => $route->id, 'start_date' => '2026-11-05']));
    $ali = Employee::factory()->create(['name' => 'Ali Cutter', 'employee_type' => Employee::TYPE_WAGE]);
    app(PtcTransactions::class)->issueStage($ptc, $ptc->stages()->orderBy('sequence')->first(), '60', Worker::from('employee', $ali->id, null), Carbon::parse('2026-11-05'));
    $issue = PtcTransaction::query()->where('type', 'stage_issue')->sole();

    $this->get(route('production.ptcs.show', $ptc))->assertSee(route('production.ptcs.slip', [$ptc, $issue]));
    $this->get(route('production.ptcs.slip', [$ptc, $issue]))->assertOk()
        ->assertSee('Hand-over Slip')->assertSee('Ali Cutter')->assertSee('Cutting')->assertSee('Embossing')->assertSee('60')->assertSee($ptc->number);

    // Every transaction has a slip, worded for what it records.
    app(PtcTransactions::class)->receiveStage($ptc, $ptc->stages()->orderBy('sequence')->first(), Worker::from('employee', $ali->id, null), '60', '0', Carbon::parse('2026-11-05'));
    $receive = PtcTransaction::query()->where('type', 'stage_receive')->sole();
    $this->get(route('production.ptcs.show', $ptc))->assertSee(route('production.ptcs.slip', [$ptc, $receive]));
    $this->get(route('production.ptcs.slip', [$ptc, $receive]))->assertOk()->assertSee('Stage Receive Slip')->assertSee('Ali Cutter')->assertSee('60');

    $this->actingAs(userWith(['ptcs.view']));
    $this->get(route('production.ptcs.slip', [$ptc, $issue]))->assertForbidden();
});
