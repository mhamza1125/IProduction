<?php

use App\Modules\Catalog\Livewire\Boms\Edit as BomEdit;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Services\BomExplosion;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Database\Seeders\CoreSeeder;
use App\Modules\Core\Models\Unit;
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

it('saves size quantities from the grid as overrides that production uses', function () {
    $sKey = 'value:'.$this->s->id;
    $lKey = 'value:'.$this->l->id;

    Livewire::test(BomEdit::class, ['bom' => $this->bom])
        ->set('gridBy', (string) $this->size->id)
        ->assertSee('Variant quantities')
        ->call('saveGrid', [
            $this->leatherLine->id => [$sKey => '0.15', 'value:'.$this->m->id => '', $lKey => '0.25'],
            $this->threadLine->id => [$sKey => 'x', $lKey => ''],
        ])->assertHasNoErrors();

    expect($this->bom->overrides()->count())->toBe(3);
    approver(BomService::class)->approve($this->bom->fresh());

    expect(gridNeed($this->ball, 'Red / S'))->toBe(['LEATHER' => '1.5000'])                    // thread not used for S
        ->and(gridNeed($this->ball, 'Blue / M'))->toBe(['LEATHER' => '2.0000', 'THREAD' => '20.0000'])
        ->and(gridNeed($this->ball, 'Blue / L'))->toBe(['LEATHER' => '2.5000', 'THREAD' => '20.0000']);
});

it('updates and clears cells, and offers a column per variant', function () {
    $sKey = 'value:'.$this->s->id;
    $page = Livewire::test(BomEdit::class, ['bom' => $this->bom])->set('gridBy', (string) $this->size->id);
    $page->call('saveGrid', [$this->leatherLine->id => [$sKey => '0.15']])->assertHasNoErrors();
    $page->call('saveGrid', [$this->leatherLine->id => [$sKey => '0.16']])->assertHasNoErrors();
    expect($this->bom->overrides()->sole()->quantity)->toBe('0.1600');

    $page->call('saveGrid', [$this->leatherLine->id => [$sKey => '']])->assertHasNoErrors();
    expect($this->bom->overrides()->count())->toBe(0);

    $redS = $this->ball->variants()->where('label', 'Red / S')->firstOrFail();
    $page->set('gridBy', 'variant')->assertSee('Red / S')
        ->call('saveGrid', [$this->leatherLine->id => ['variant:'.$redS->id => '0.3']])->assertHasNoErrors();
    expect($this->bom->overrides()->sole()->match_variant_id)->toBe($redS->id);
});

it('leaves overrides that change the component to the overrides list', function () {
    $sKey = 'value:'.$this->s->id;
    $other = Item::factory()->rawMaterial('m')->create(['code' => 'NYLON']);
    $this->bom->overrides()->create(['match_attribute_value_id' => $this->s->id, 'bom_line_id' => $this->threadLine->id, 'component_item_id' => $other->id]);

    Livewire::test(BomEdit::class, ['bom' => $this->bom])->set('gridBy', (string) $this->size->id)
        ->assertSee('see overrides')
        ->call('saveGrid', [$this->threadLine->id => [$sKey => '5']])->assertHasNoErrors();

    expect($this->bom->overrides()->sole()->component_item_id)->toBe($other->id)
        ->and($this->bom->overrides()->sole()->quantity)->toBeNull();
});

it('refuses bad cells, foreign lines and columns, approved BOMs and users without permission', function () {
    $sKey = 'value:'.$this->s->id;
    $page = Livewire::test(BomEdit::class, ['bom' => $this->bom])->set('gridBy', (string) $this->size->id);

    foreach (['-1', '0', 'abc', '1.123456', '99999999999'] as $bad) {
        $page->call('saveGrid', [$this->leatherLine->id => [$sKey => $bad]])->assertHasErrors('grid');
    }
    $page->call('saveGrid', [999999 => [$sKey => '1']])->assertHasErrors('grid');
    $page->call('saveGrid', [$this->leatherLine->id => ['value:999999' => '1']])->assertHasErrors('grid');
    $page->call('saveGrid', 'junk')->assertHasErrors('grid');
    expect($this->bom->overrides()->count())->toBe(0);

    $this->actingAs(userWith(['boms.view']));
    Livewire::test(BomEdit::class, ['bom' => $this->bom])->call('saveGrid', [])->assertForbidden();

    $this->actingAs(admin());
    approver(BomService::class)->approve($this->bom->fresh());
    // Refused on an approved version (shown to the user as an error); nothing is stored.
    Livewire::test(BomEdit::class, ['bom' => $this->bom->fresh()])->set('gridBy', (string) $this->size->id)
        ->assertDontSee('Save variant quantities')
        ->call('saveGrid', [$this->leatherLine->id => [$sKey => '0.3']]);
    expect($this->bom->overrides()->count())->toBe(0);
});

it('explains why the grid is empty instead of hiding it', function () {
    $single = Item::factory()->finished()->create(['code' => 'PLAIN']);
    $bom = app(BomService::class)->newVersion($single);

    Livewire::test(BomEdit::class, ['bom' => $bom])->assertSee('Variant quantities')->assertSee('Add the components above and select Save');

    $bom->lines()->create(['component_item_id' => $this->leather->id, 'quantity' => '1', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => 0]);
    Livewire::test(BomEdit::class, ['bom' => $bom->fresh()])->assertSee('This item has only one variant');

    // An item with sizes opens on the size columns.
    Livewire::test(BomEdit::class, ['bom' => $this->bom])->assertSet('gridBy', (string) $this->size->id)->assertSee('Save variant quantities');
});
