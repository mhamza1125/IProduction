<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Livewire\Labels\Index as LabelScreen;
use App\Modules\Inventory\Livewire\Adjustments\Form as AdjustmentForm;
use App\Modules\Inventory\Models\Location;
use App\Support\Barcodes\Barcodes;
use App\Support\Barcodes\ScanLookup;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->variant = Item::factory()->finished()->create(['code' => 'GLV-100'])->variants()->first();
    $this->variant->update(['barcode' => '8960000000017']);
});

it('generates Code 128 and QR codes', function () {
    $b = app(Barcodes::class);
    // Code 128: start code B (11010010000), the data, checksum, stop (1100011101011): the symbol starts and ends with those.
    $modules = $b->code128Modules('ABC');
    expect($modules)->toStartWith('11010010000')->toEndWith('1100011101011')
        ->and(strlen($modules))->toBe(11 * 6 + 2);                 // start + 3 characters + checksum + stop (13 modules)
    expect($b->code128('GLV-100'))->toContain('<svg')->and($b->qr('https://example.com/ptc/1'))->toContain('<svg')
        ->and($b->dataUri('qr', 'LOT-1'))->toStartWith('data:image/svg+xml;base64,');
    expect(fn () => $b->code128("bad\x01code"))->toThrow(InvalidArgumentException::class);
});

it('finds what a scanned code is', function () {
    $lookup = app(ScanLookup::class);
    expect($lookup->find('8960000000017'))->toMatchArray(['type' => 'variant', 'id' => $this->variant->id])
        ->and($lookup->find('GLV-100'))->toMatchArray(['type' => 'variant', 'id' => $this->variant->id])   // item code of a one-variant item
        ->and($lookup->find(Location::mainStore()->code))->toMatchArray(['type' => 'location'])
        ->and($lookup->find('NOPE'))->toBeNull()
        ->and($lookup->find(Location::mainStore()->code, ['variant']))->toBeNull();
});

it('fills a stock count line from a scan and moves to the quantity', function () {
    Livewire::test(AdjustmentForm::class)->call('scan', '8960000000017')
        ->assertSet('lines.0.item_variant_id', $this->variant->id)->assertDispatched('focus-field', field: 'lines.0.quantity')
        ->call('scan', '8960000000017')->assertSet('lines.1.item_variant_id', $this->variant->id)
        ->call('scan', 'NOPE')->assertDispatched('toast');
});

it('prints labels from a template, with permissions', function () {
    Livewire::test(LabelScreen::class)->call('create')->set('name', 'Shelf 50x25')->set('entity', 'variant')->set('fields', ['name', 'price'])->call('save')->assertHasNoErrors();
    Livewire::test(LabelScreen::class)->call('create')->set('name', 'Bad')->set('width_mm', '5')->set('fields', ['nope'])->call('save')->assertHasErrors(['width_mm', 'fields.0']);
    $template = DB::table('label_templates')->sole();

    $this->get(route('core.labels.print', ['template' => $template->id, 'ids' => $this->variant->id, 'copies' => 3]))
        ->assertOk()->assertSee('8960000000017')->assertSee('data:image/svg+xml;base64,', false);
    $this->get(route('core.labels.print', ['template' => $template->id, 'ids' => $this->variant->id, 'pdf' => 1]))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('catalog.items.show', $this->variant->item_id))->assertSee(route('core.labels.print', ['template' => $template->id, 'ids' => $this->variant->id, 'pdf' => 1]));

    $this->actingAs(userWith(['labels.print']));   // may print labels but not see items
    $this->get(route('core.labels.print', ['template' => $template->id, 'ids' => $this->variant->id]))->assertForbidden();
    $this->actingAs(userWith(['labels.view']));
    Livewire::test(LabelScreen::class)->call('create')->set('name', 'X')->call('save')->assertForbidden();
});
