<?php

use App\Modules\Catalog\Livewire\Boms\Edit as BomEdit;
use App\Modules\Catalog\Livewire\Items;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Core\Database\Seeders\CoreSeeder;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Models\UnitConversion;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(CoreSeeder::class);
    $this->actingAs(admin());
});

it('lists products and materials apart, each with its own menu link', function () {
    Item::factory()->finished()->create(['code' => 'BALL', 'name' => 'Football']);
    Item::factory()->rawMaterial('kg')->create(['code' => 'LEA', 'name' => 'Leather']);

    $this->get(route('catalog.products.index'))->assertOk()->assertSee('Football')->assertDontSee('Leather')->assertSee('New product');
    $this->get(route('catalog.materials.index'))->assertOk()->assertSee('Leather')->assertDontSee('Football')->assertSee('New material');
    $this->get(route('catalog.items.index'))->assertOk()->assertSee('Football')->assertSee('Leather');
    $palm = Item::factory()->finished()->create(['code' => 'PALM', 'name' => 'Cut palm', 'type' => Item::SEMI_FINISHED, 'can_sell' => false]);
    $this->get(route('catalog.semi-finished.index'))->assertOk()->assertSee('Cut palm')->assertDontSee('Football')->assertDontSee('Leather')->assertSee('New semi-finished');
    $this->get(route('catalog.products.index'))->assertDontSee('Cut palm');
    $this->get(route('catalog.semi-finished.index'))->assertDontSee('All types');   // one type per tab: no type filter
    $this->get(route('catalog.items.index'))->assertSee('All types');
    // Each item page offers a new item of its own kind.
    $this->get(route('catalog.items.show', $palm))->assertSee('New semi-finished')->assertSee(route('catalog.items.create', ['type' => 'semi_finished']), false);
    $this->get(route('dashboard'))->assertSee(route('catalog.products.index'))->assertSee(route('catalog.materials.index'));
});

it('opens a new material or product with its type, and has no Track by lot box', function () {
    $this->get(route('catalog.items.create', ['type' => 'raw_material']))->assertOk()->assertDontSee('Track by lot');
    Livewire::withQueryParams(['type' => 'raw_material'])->test(Items\Form::class)->assertSet('type', Item::RAW_MATERIAL);
    Livewire::withQueryParams(['type' => 'finished_good'])->test(Items\Form::class)->assertSet('type', Item::FINISHED_GOOD)->assertSet('can_make', true);
});

it('accepts an empty or zero base quantity and leaves zero lines out of production', function () {
    $ball = Item::factory()->finished()->create(['code' => 'BALL']);
    $leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEA']);
    $thread = Item::factory()->rawMaterial('m')->create(['code' => 'THR']);
    $bom = app(BomService::class)->newVersion($ball);

    Livewire::test(BomEdit::class, ['bom' => $bom])
        ->set('lines', [
            ['id' => null, 'component_item_id' => $leather->id, 'component_variant_id' => null, 'quantity' => '', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => '0', 'stage_id' => null, 'is_optional' => false, 'notes' => ''],
            ['id' => null, 'component_item_id' => $thread->id, 'component_variant_id' => null, 'quantity' => '2', 'unit_id' => Unit::where('symbol', 'm')->value('id'), 'wastage_percent' => '0', 'stage_id' => null, 'is_optional' => false, 'notes' => ''],
        ])->call('save')->assertHasNoErrors();

    expect($bom->lines()->where('component_item_id', $leather->id)->value('quantity'))->toBe('0.0000');
    approver(BomService::class)->approve($bom->fresh());

    $rows = collect(app(BomExplosion::class)->explode($ball->variants()->first(), '10'))->map(fn ($r) => $r['variant']->item->code)->all();
    expect($rows)->toBe(['THR']);
});

it('puts a unit converter with the configured conversions in the top bar', function () {
    UnitConversion::query()->create(['from_unit_id' => Unit::where('symbol', 'kg')->value('id'), 'to_unit_id' => Unit::where('symbol', 'g')->value('id'), 'factor' => '1000']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Unit converter')->assertSee('1000.000000', false);
});

it('lets the stock unit change until the item is used', function () {
    $item = Item::factory()->rawMaterial('kg')->create(['code' => 'FOAM']);
    $metre = Unit::where('symbol', 'm')->value('id');

    Livewire::test(Items\Form::class, ['item' => $item])->assertSee('Can be changed until the item is used anywhere.')
        ->set('stock_unit_id', $metre)->call('save')->assertHasNoErrors();
    expect($item->fresh()->stock_unit_id)->toBe($metre);

    markUsedWhen(Item::class, fn (Item $i) => $i->is($item));
    Livewire::test(Items\Form::class, ['item' => $item->fresh()])->assertSee('Fixed: this item is already used')
        ->set('stock_unit_id', Unit::where('symbol', 'kg')->value('id'))->call('save');
    expect($item->fresh()->stock_unit_id)->toBe($metre);
});

it('gives access to one kind of item with its own permissions', function () {
    $ball = Item::factory()->finished()->create(['code' => 'BALL', 'name' => 'Football']);
    $leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEA', 'name' => 'Leather']);
    Artisan::call('permissions:sync');
    $this->actingAs(userWith(['materials.view', 'materials.create', 'materials.edit']));

    $this->get(route('catalog.materials.index'))->assertOk()->assertSee('Leather')->assertDontSee('>Products<', false);
    $this->get(route('catalog.products.index'))->assertForbidden();
    $this->get(route('catalog.items.index'))->assertForbidden();
    $this->get(route('catalog.items.show', $leather))->assertOk();
    $this->get(route('catalog.items.show', $ball))->assertForbidden();
    $this->get(route('catalog.items.edit', $ball))->assertForbidden();

    Livewire::test(Items\Form::class)->assertSet('type', Item::RAW_MATERIAL);   // starts with the kind allowed
    Livewire::test(Items\Form::class, ['item' => $leather])->set('type', Item::FINISHED_GOOD)->call('save')->assertForbidden();
    Livewire::test(Items\Form::class, ['item' => $leather])->set('name', 'Cow leather')->call('save')->assertHasNoErrors();
    expect($leather->fresh()->name)->toBe('Cow leather');

    // items.* still covers every kind.
    $this->actingAs(userWith(['items.view']));
    $this->get(route('catalog.products.index'))->assertOk();
    $this->get(route('catalog.materials.index'))->assertOk();
});
