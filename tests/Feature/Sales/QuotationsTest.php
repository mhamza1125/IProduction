<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\People\Models\Customer;
use App\Modules\Reports\Services\Reports;
use App\Modules\Sales\Livewire\Quotations\Form as QuoteForm;
use App\Modules\Sales\Livewire\Quotations\Show as QuoteShow;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\Quotations;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->customer = Customer::factory()->create(['name' => 'Hamburg Sports', 'currency_code' => 'USD']);
    $this->glove = Item::factory()->finished()->create()->variants()->first();
    $this->ball = Item::factory()->finished()->create()->variants()->first();
    $this->quotes = app(Quotations::class);
});

function quote(array $header = []): Quotation
{
    return app(Quotations::class)->save(null, $header + ['customer_id' => test()->customer->id, 'quote_date' => today()->format('Y-m-d'), 'valid_until' => today()->addDays(30)->format('Y-m-d'), 'terms' => '30% advance'], [
        ['item_variant_id' => test()->glove->id, 'quantity' => '100', 'unit_price' => '12.5'],
        ['item_variant_id' => test()->ball->id, 'quantity' => '50', 'unit_price' => '8'],
    ]);
}

it('creates, sends, revises and keeps the history', function () {
    $q = quote();
    expect($q->total)->toBe('1650.00')->and($q->status)->toBe('draft')->and($q->label())->toBe($q->number)->and($q->currency_code)->toBe('USD');

    $this->quotes->send($q);
    expect(fn () => $this->quotes->save($q, ['customer_id' => $this->customer->id, 'quote_date' => today()->format('Y-m-d'), 'valid_until' => today()->format('Y-m-d')], [['item_variant_id' => $this->glove->id, 'quantity' => '1', 'unit_price' => '1']]))
        ->toThrow(DocumentException::class, 'revision');

    $r1 = $this->quotes->revise($q->fresh());
    expect($r1->number)->toBe($q->number)->and($r1->revision)->toBe(1)->and($r1->label())->toBe($q->number.' R1')->and($r1->status)->toBe('draft')
        ->and($r1->lines)->toHaveCount(2)->and($q->fresh()->status)->toBe('revised')->and($r1->previous_id)->toBe($q->id);
    expect(fn () => $this->quotes->revise($q->fresh()))->toThrow(DocumentException::class);

    $this->quotes->save($r1, ['customer_id' => $this->customer->id, 'quote_date' => today()->format('Y-m-d'), 'valid_until' => today()->addDays(10)->format('Y-m-d')],
        [['item_variant_id' => $this->glove->id, 'quantity' => '120', 'unit_price' => '12']]);
    expect($r1->fresh()->total)->toBe('1440.00')->and($q->fresh()->total)->toBe('1650.00');   // the old revision is unchanged
});

it('expires quotations past their validity, and they can no longer be accepted', function () {
    $q = quote(['quote_date' => '2026-01-01', 'valid_until' => '2026-01-31']);
    $this->quotes->send($q);
    $kept = quote();

    expect($this->quotes->expire(Carbon::parse('2026-02-01')))->toBe(1)
        ->and($q->fresh()->status)->toBe('expired')->and($kept->fresh()->status)->toBe('draft');
    expect(fn () => $this->quotes->accept($q->fresh()))->toThrow(DocumentException::class)
        ->and(fn () => $this->quotes->convert($q->fresh()))->toThrow(DocumentException::class, 'expired');
    $this->artisan('quotations:expire')->assertSuccessful();
});

it('converts all or selected lines to a sales order, linked both ways', function () {
    $q = quote();
    $glove = $q->lines()->where('item_variant_id', $this->glove->id)->first();
    $ball = $q->lines()->where('item_variant_id', $this->ball->id)->first();

    $order = $this->quotes->convert($q, [$glove->id => '60']);
    expect($order->status)->toBe('draft')->and($order->quotation_id)->toBe($q->id)->and($order->lines)->toHaveCount(1)
        ->and($order->lines->first()->quantity)->toBe('60.0000')->and($order->lines->first()->quotation_line_id)->toBe($glove->id)
        ->and($q->fresh()->status)->toBe('accepted')->and($glove->fresh()->ordered_qty)->toBe('60.0000');

    expect(fn () => $this->quotes->convert($q->fresh(), [$glove->id => '50']))->toThrow(DocumentException::class, 'not ordered yet');
    $rest = $this->quotes->convert($q->fresh());
    expect($rest->lines->pluck('quantity')->all())->toBe(['40.0000', '50.0000'])->and($q->fresh()->orders)->toHaveCount(2);
    expect(fn () => $this->quotes->convert($q->fresh()))->toThrow(DocumentException::class, 'Nothing left');

    $rows = app(Reports::class)->find('quotation-conversion')->rows(['from' => today()->startOfYear()->format('Y-m-d'), 'to' => today()->endOfYear()->format('Y-m-d')]);
    expect($rows->first())->toMatchArray(['customer' => 'Hamburg Sports', 'quotations' => 1, 'converted' => 1, 'rate' => '100%', 'quoted' => '1650.00', 'ordered' => '1650.00']);
});

it('rejects with a reason and works from the screens with permissions', function () {
    $q = quote();
    expect(fn () => $this->quotes->reject($q, ''))->toThrow(DocumentException::class, 'reason');
    Livewire::test(QuoteShow::class, ['quotation' => $q])->set('reason', 'Price too high')->call('reject');
    expect($q->fresh()->status)->toBe('rejected')->and($q->fresh()->status_reason)->toBe('Price too high');

    Livewire::test(QuoteForm::class)->set('customer_id', $this->customer->id)->set('valid_until', today()->subDay()->format('Y-m-d'))
        ->set('lines.0.item_variant_id', $this->glove->id)->set('lines.0.quantity', '0')->set('lines.0.unit_price', '1')
        ->call('save')->assertHasErrors(['valid_until', 'lines.0.quantity']);
    Livewire::test(QuoteForm::class)->set('customer_id', $this->customer->id)->set('lines.0.item_variant_id', $this->glove->id)->set('lines.0.quantity', '5')->set('lines.0.unit_price', '2')
        ->call('save')->assertHasNoErrors()->assertRedirect();
    $this->get(route('sales.quotations.print', $q))->assertOk();

    $this->actingAs(userWith(['quotations.view']));
    $this->get(route('sales.quotations.index'))->assertOk()->assertSee($q->number);
    Livewire::test(QuoteShow::class, ['quotation' => $q])->call('revise')->assertForbidden();
    Livewire::test(QuoteShow::class, ['quotation' => quote()])->call('convert')->assertForbidden();
    $this->get(route('sales.quotations.print', $q))->assertForbidden();
});
