<?php

use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Livewire\Orders\Form as OrderForm;
use App\Modules\Sales\Models\SalesOrder;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $size = Attribute::create(['name' => 'Size']);
    $values = collect(['10oz', '12oz', '16oz'])->map(fn ($v, $i) => $size->values()->create(['value' => $v, 'sort_order' => $i]));
    $this->glove = Item::factory()->finished()->create(['code' => 'GLV', 'default_selling_price' => '12.50']);
    app(VariantGenerator::class)->generate($this->glove, [$size->id => $values->pluck('id')->all()]);
    $this->v = $this->glove->variants()->where('label', '!=', '')->get()->keyBy('label');
    $this->customer = Customer::factory()->create(['currency_code' => 'USD']);
});

it('adds one order line per size from the Add by size row and saves them', function () {
    $page = Livewire::test(OrderForm::class)->set('customer_id', $this->customer->id)->set('order_date', '2026-12-31')->set('due_date', '2027-02-15')
        ->set('matrixItemId', $this->glove->id)->assertSee('10oz')->assertSee('16oz')
        ->set('matrixQty.'.$this->v['10oz']->id, '200')->set('matrixQty.'.$this->v['16oz']->id, '100')
        ->call('addMatrixLines')->assertHasNoErrors()->assertSet('matrixQty', []);

    $lines = collect($page->get('lines'))->keyBy('item_variant_id');
    expect($lines)->toHaveCount(2)
        ->and($lines[$this->v['10oz']->id]['quantity'])->toBe('200')
        ->and($lines[$this->v['16oz']->id]['due_date'])->toBe('2027-02-15')
        ->and($lines[$this->v['16oz']->id]['unit_price'])->not->toBe('');

    // The same size again adds to its line.
    $page->set('matrixQty.'.$this->v['10oz']->id, '50')->call('addMatrixLines');
    expect(collect($page->get('lines'))->firstWhere('item_variant_id', $this->v['10oz']->id)['quantity'])->toBe('250.0000');

    $page->call('save')->assertHasNoErrors();
    $order = SalesOrder::query()->sole();
    expect($order->lines()->count())->toBe(2)
        ->and((string) $order->lines()->where('item_variant_id', $this->v['10oz']->id)->value('quantity'))->toBe('250.0000');
});

it('asks for a product and at least one valid quantity', function () {
    Livewire::test(OrderForm::class)->call('addMatrixLines')->assertHasErrors('matrix');
    Livewire::test(OrderForm::class)->set('matrixItemId', $this->glove->id)->call('addMatrixLines')->assertHasErrors('matrix');
    Livewire::test(OrderForm::class)->set('matrixItemId', $this->glove->id)->set('matrixQty.'.$this->v['12oz']->id, '-3')->call('addMatrixLines')->assertHasErrors('matrix');
    Livewire::test(OrderForm::class)->set('matrixItemId', 999999)->set('matrixQty.1', '5')->call('addMatrixLines')->assertHasErrors('matrix');
});
