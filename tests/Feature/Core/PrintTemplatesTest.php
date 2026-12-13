<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Livewire\Settings\PrintTemplates as Screen;
use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\PrintTemplate;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\CustomFields;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->pt = app(PrintTemplates::class);
});

function ptOrder(): PurchaseOrder
{
    $variant = Item::factory()->rawMaterial('pcs')->create(['code' => 'PT-ITEM', 'name' => 'Template leather'])->variants()->first();
    $po = app(PurchaseOrders::class)->saveDraft(null, ['vendor_id' => Vendor::factory()->create(['name' => 'Printing Vendor'])->id, 'order_date' => '2026-05-01', 'notes' => 'Deliver to gate 2'], [[
        'item_variant_id' => $variant->id, 'stage_id' => null, 'description' => '', 'quantity' => '12', 'unit_id' => Unit::where('symbol', 'pcs')->value('id'), 'rate' => '150', 'expected_date' => null,
    ]]);

    return approver(DocumentWorkflow::class)->approve($po);
}

it('registers the eight document types', function () {
    expect(array_keys($this->pt->types()))->toEqualCanonicalizing(['invoice', 'proforma', 'delivery', 'packing_list', 'purchase_order', 'goods_receipt', 'payment', 'payslip']);
    foreach ($this->pt->types() as $type) {
        $sample = $type->sample();
        expect(array_keys($sample))->toBe(['heading', 'number', 'party', 'fields', 'lines', 'totals', 'custom'])
            ->and(array_diff($type->defaultColumns(), array_keys($type->columns())))->toBe([]);
    }
});

it('keeps settings to allowed values only and never renders HTML', function () {
    $type = $this->pt->type('purchase_order');
    $s = $this->pt->normalise($type, ['paper' => 'huge', 'font_size' => 99, 'logo' => 'top', 'columns' => ['rate', 'sku', 'evil'], 'fields' => ['date', 'password'],
        'header_text' => '<script>alert(1)</script>Head', 'signatures' => ['A', '', 'B', 'C', 'D', 'E'], 'terms' => '{{ phpinfo() }}']);
    expect($s['paper'])->toBe('a4')->and($s['font_size'])->toBe(14)->and($s['logo'])->toBe('left')->and($s['columns'])->toBe(['rate', 'sku'])
        ->and($s['fields'])->toBe(['date'])->and($s['header_text'])->toBe('alert(1)Head')->and($s['signatures'])->toBe(['A', 'B', 'C', 'D']);

    $t = $this->pt->save(null, 'purchase_order', 'Escaped', ['terms' => '<b>bold</b> & {{ 1+1 }}', 'columns' => ['sku', 'amount']], true);
    $html = $this->get(route('purchasing.orders.print', ptOrder()).'?template='.$t->id)->assertOk()->getContent();
    expect($html)->toContain('bold &amp; {{ 1+1 }}')->not->toContain('<b>bold</b>')->not->toContain('>2<');
});

it('prints with the default template, a chosen one, or the standard layout', function () {
    $po = ptOrder();
    $url = route('purchasing.orders.print', $po);
    CustomField::query()->create(['entity' => 'purchase_order', 'key' => 'buyer', 'label' => 'Buyer', 'type' => 'text', 'is_active' => true]);
    app(CustomFields::class)->forget();
    app(CustomFields::class)->save($po, ['buyer' => 'Asif']);

    $default = $this->pt->save(null, 'purchase_order', 'Compact', ['columns' => ['sku', 'quantity', 'amount'], 'fields' => ['date', 'notes'], 'custom_fields' => ['buyer'],
        'header_text' => 'NTN 1234567', 'terms' => 'Pay in 30 days.', 'signatures' => ['Buyer', 'Director'], 'paper' => 'a5'], true);
    $other = $this->pt->save(null, 'purchase_order', 'Detailed', ['columns' => ['description', 'rate']], false);
    app(CustomFields::class)->forget();
    $this->get($url)->assertOk()->assertSee('NTN 1234567')->assertSee('Pay in 30 days.')->assertSee('Deliver to gate 2')->assertSee('Asif')->assertSee('Director')
        ->assertSee('PT-ITEM')->assertDontSee('Template leather');
    $this->get($url.'?template='.$other->id)->assertOk()->assertSee('Template leather')->assertDontSee('NTN 1234567');
    // The standard layout prints the item name and no template text.
    $this->get($url.'?template=standard')->assertOk()->assertSee('Template leather')->assertDontSee('NTN 1234567')->assertDontSee('Pay in 30 days.');
    $this->get($url.'?template=999999')->assertNotFound();
    $this->get($url.'?template='.$default->id.'&pdf=1')->assertOk()->assertHeader('content-type', 'application/pdf');

    // Only one default per type.
    $this->pt->save($other, 'purchase_order', 'Detailed', $other->settings, true);
    expect(PrintTemplate::query()->where('is_default', true)->pluck('name')->all())->toBe(['Detailed']);
});

it('exports and imports a template as a file', function () {
    $t = $this->pt->save(null, 'invoice', 'Export me', ['paper' => 'letter', 'columns' => ['sku', 'hs_code', 'amount'], 'terms' => 'Thanks'], false);
    $json = $this->get(route('core.print-templates.export', $t))->assertOk()->streamedContent();
    $copy = $this->pt->import($json);
    expect($copy->type)->toBe('invoice')->and($copy->name)->toBe('Export me')->and($copy->settings['paper'])->toBe('letter')
        ->and($copy->settings['columns'])->toBe(['sku', 'hs_code', 'amount'])->and($copy->is_default)->toBeFalse();
    expect(fn () => $this->pt->import('{"format":"other"}'))->toThrow(DocumentException::class);
    expect(fn () => $this->pt->import(json_encode(['format' => PrintTemplates::FORMAT, 'type' => 'nope', 'settings' => []])))->toThrow(DocumentException::class);
});

it('designs templates on screen with a live preview and permissions', function () {
    Livewire::test(Screen::class)->set('type', 'purchase_order')->call('create')->set('name', 'Screen made')->set('settings.paper', 'a5')
        ->set('settings.header_text', 'Hello header')->call('moveColumn', 'description', -1)->assertSee('print-templates/preview')->call('save')->assertHasNoErrors();
    $t = PrintTemplate::query()->where('name', 'Screen made')->sole();
    expect($t->is_default)->toBeTrue()->and($t->settings['columns'][0])->toBe('description')->and($t->settings['paper'])->toBe('a5');
    $s = base64_encode((string) json_encode(['header_text' => 'Preview head', 'columns' => ['sku']]));
    $this->get(route('core.print-templates.preview', ['type' => 'payslip', 's' => $s]))->assertOk()->assertSee('Preview head')->assertSee('Salary slip');

    $file = UploadedFile::fake()->createWithContent('t.json', (string) json_encode($this->pt->export($t)));
    Livewire::test(Screen::class)->set('file', $file)->call('importFile')->assertHasNoErrors();
    expect(PrintTemplate::query()->where('name', 'Screen made')->count())->toBe(2);

    $this->actingAs(userWith(['print_templates.view']));
    $this->get(route('core.settings.print-templates'))->assertOk();
    Livewire::test(Screen::class)->call('create')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('core.settings.print-templates'))->assertForbidden();
});
