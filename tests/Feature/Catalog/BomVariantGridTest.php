<?php

use App\Modules\Catalog\Livewire\Boms\Edit as BomEdit;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Database\Seeders\CoreSeeder;
use App\Modules\Core\Models\Unit;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(CoreSeeder::class);
    $this->actingAs(admin());

    $this->color = Attribute::create(['name' => 'Color']);
    $this->size = Attribute::create(['name' => 'Size']);
    $red = $this->color->values()->create(['value' => 'Red']);
    $blue = $this->color->values()->create(['value' => 'Blue']);
    $this->s = $this->size->values()->create(['value' => 'S', 'sort_order' => 1]);
    $this->m = $this->size->values()->create(['value' => 'M', 'sort_order' => 2]);
    $this->l = $this->size->values()->create(['value' => 'L', 'sort_order' => 3]);

    $this->ball = Item::factory()->finished()->create(['code' => 'BALL']);
    app(VariantGenerator::class)->generate($this->ball, [$this->color->id => [$red->id, $blue->id], $this->size->id => [$this->s->id, $this->m->id, $this->l->id]]);
    $this->leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEATHER']);
    $this->thread = Item::factory()->rawMaterial('m')->create(['code' => 'THREAD']);

    $this->bom = app(BomService::class)->newVersion($this->ball);
    $kg = Unit::where('symbol', 'kg')->value('id');
    $m = Unit::where('symbol', 'm')->value('id');
    $this->leatherLine = $this->bom->lines()->create(['component_item_id' => $this->leather->id, 'quantity' => '0.2', 'unit_id' => $kg, 'wastage_percent' => 0, 'sort_order' => 0]);
    $this->threadLine = $this->bom->lines()->create(['component_item_id' => $this->thread->id, 'quantity' => '2', 'unit_id' => $m, 'wastage_percent' => 0, 'sort_order' => 1]);
});

function gridNeed(Item $ball, string $label): array
{
    return collect(app(BomExplosion::class)->explode($ball->variants()->where('label', $label)->firstOrFail(), '10'))
        ->mapWithKeys(fn ($r) => [$r['variant']->item->code => $r['quantity']])->all();
}

/** The BOM page with the size columns; rows are 0 = leather, 1 = thread. */
function gridPage(): Testable
{
    return Livewire::test(BomEdit::class, ['bom' => test()->bom->fresh()])->set('gridBy', (string) test()->size->id);
}

it('saves size quantities typed in the components table, which production then uses', function () {
    $sKey = 'value:'.$this->s->id;
    $lKey = 'value:'.$this->l->id;

    gridPage()->assertSee('Base quantity')->assertSee('S')->assertSee('L')
        ->set("cells.0.$sKey", '0.15')->set("cells.0.$lKey", '0.25')->set("cells.1.$sKey", '0')
        ->call('save')->assertHasNoErrors();

    expect($this->bom->overrides()->count())->toBe(3);
    approver(BomService::class)->approve($this->bom->fresh());

    expect(gridNeed($this->ball, 'Red / S'))->toBe(['LEATHER' => '1.5000'])                    // thread not used for S
        ->and(gridNeed($this->ball, 'Blue / M'))->toBe(['LEATHER' => '2.0000', 'THREAD' => '20.0000'])
        ->and(gridNeed($this->ball, 'Blue / L'))->toBe(['LEATHER' => '2.5000', 'THREAD' => '20.0000']);
});

it('saves a new component and its size quantities in one go, with a zero base', function () {
    $lining = Item::factory()->rawMaterial('m')->create(['code' => 'LINING']);
    $mKey = 'value:'.$this->m->id;
    $page = gridPage()->call('addLine');
    $page->set('lines.2.component_item_id', $lining->id)->set('lines.2.unit_id', Unit::where('symbol', 'm')->value('id'))->set('lines.2.quantity', '')
        ->set("cells.2.$mKey", '0.5')->call('save')->assertHasNoErrors();

    $line = $this->bom->lines()->where('component_item_id', $lining->id)->sole();
    expect($line->quantity)->toBe('0.0000')
        ->and($this->bom->overrides()->where('bom_line_id', $line->id)->sole()->quantity)->toBe('0.5000');
    approver(BomService::class)->approve($this->bom->fresh());
    expect(gridNeed($this->ball, 'Red / M'))->toHaveKey('LINING')->and(gridNeed($this->ball, 'Red / S'))->not->toHaveKey('LINING');
});

it('updates, copies and clears columns, and offers a column per variant', function () {
    $sKey = 'value:'.$this->s->id;
    $mKey = 'value:'.$this->m->id;
    $page = gridPage()->set("cells.0.$sKey", '0.15')->call('save');
    $page->set("cells.0.$sKey", '0.16')->call('save')->assertHasNoErrors();
    expect($this->bom->overrides()->sole()->quantity)->toBe('0.1600');

    $page->call('copyColumn', $sKey, $mKey)->assertSet("cells.0.$mKey", '0.16')->call('save');
    expect($this->bom->overrides()->count())->toBe(2);
    $page->call('clearColumn', $sKey)->call('clearColumn', $mKey)->call('save');
    expect($this->bom->overrides()->count())->toBe(0);

    $redS = $this->ball->variants()->where('label', 'Red / S')->firstOrFail();
    $page->set('gridBy', 'variant')->assertSee('Red / S')->set('cells.0.variant:'.$redS->id, '0.3')->call('save')->assertHasNoErrors();
    expect($this->bom->overrides()->sole()->match_variant_id)->toBe($redS->id);
});

it('leaves overrides that change the component to the overrides list', function () {
    $sKey = 'value:'.$this->s->id;
    $other = Item::factory()->rawMaterial('m')->create(['code' => 'NYLON']);
    $this->bom->overrides()->create(['match_attribute_value_id' => $this->s->id, 'bom_line_id' => $this->threadLine->id, 'component_item_id' => $other->id]);

    gridPage()->assertSee('see overrides')->set("cells.1.$sKey", '5')->call('save')->assertHasNoErrors();

    expect($this->bom->overrides()->sole()->component_item_id)->toBe($other->id)
        ->and($this->bom->overrides()->sole()->quantity)->toBeNull();
});

it('refuses bad quantities, users without permission and approved versions', function () {
    $sKey = 'value:'.$this->s->id;
    foreach (['-1', 'abc', '1.123456', '99999999999'] as $bad) {
        gridPage()->set("cells.0.$sKey", $bad)->call('save')->assertHasErrors("cells.0.$sKey");
    }
    gridPage()->set('cells.0.value:999999', '1')->call('save')->assertHasNoErrors();   // a column not on screen is ignored
    expect($this->bom->overrides()->count())->toBe(0);

    $this->actingAs(userWith(['boms.view']));
    gridPage()->call('save')->assertForbidden();

    $this->actingAs(admin());
    approver(BomService::class)->approve($this->bom->fresh());
    gridPage()->assertDontSee('Copy…')->set("cells.0.$sKey", '0.3')->call('save');
    expect($this->bom->overrides()->count())->toBe(0);
});

it('shows no size columns for an item with one variant', function () {
    $single = Item::factory()->finished()->create(['code' => 'PLAIN']);
    $bom = app(BomService::class)->newVersion($single);
    $bom->lines()->create(['component_item_id' => $this->leather->id, 'quantity' => '1', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => 0]);

    Livewire::test(BomEdit::class, ['bom' => $bom])->assertDontSee('Copy…')->assertDontSee('Columns');
    Livewire::test(BomEdit::class, ['bom' => $this->bom])->assertSet('gridBy', (string) $this->size->id)->assertSee('Copy…');
});
