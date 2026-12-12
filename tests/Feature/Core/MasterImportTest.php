<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Livewire\Imports\Index as ImportScreen;
use App\Modules\Core\Models\Unit;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use App\Support\Imports\MasterImports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->imports = app(MasterImports::class);
});

function csvFile(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    $f = fopen($path, 'w');
    $headings = array_keys($rows[0]);
    fputcsv($f, $headings);
    foreach ($rows as $r) {
        fputcsv($f, array_map(fn ($h) => $r[$h] ?? '', $headings));   // in the heading order
    }
    fclose($f);

    return $path;
}

function itemRow(array $over = []): array
{
    return $over + ['code' => 'GLV-1', 'name' => 'Glove', 'type' => 'finished_good', 'unit' => 'pcs', 'can_buy' => 'no', 'can_make' => 'yes', 'can_sell' => 'yes',
        'selling_price' => '12.5', 'purchase_cost' => '', 'min_stock' => '', 'hs_code' => '4203.21', 'tax_category' => '', 'description' => ''];
}

it('checks a file without saving anything: errors per row and column, create vs update', function () {
    Item::factory()->finished()->create(['code' => 'OLD-1', 'stock_unit_id' => Unit::where('symbol', 'pcs')->value('id')]);
    $path = csvFile([
        itemRow(),
        itemRow(['code' => 'OLD-1', 'name' => 'Renamed']),
        itemRow(['code' => 'BAD 1', 'type' => 'toy', 'unit' => 'zz', 'selling_price' => '-3']),
        itemRow(['code' => 'GLV-1']),
        itemRow(['code' => 'NOBUY', 'can_buy' => 'no', 'can_make' => 'no']),
    ]);
    $plan = $this->imports->dryRun('items', $path);

    expect([$plan['creates'], $plan['updates'], $plan['errors']])->toBe([1, 1, 3])
        ->and(array_column($plan['rows'], 'action'))->toBe(['create', 'update', 'error', 'error', 'error'])
        ->and(array_keys($plan['rows'][2]['errors']))->toBe(['code', 'selling_price', 'type', 'unit'])
        ->and($plan['rows'][3]['errors']['code'])->toContain('twice')
        ->and($plan['rows'][4]['errors'])->toHaveKey('can_buy')
        ->and(Item::query()->where('code', 'GLV-1')->exists())->toBeFalse();     // the dry run saved nothing

    expect(fn () => $this->imports->commit('items', $path, 'items.csv'))->toThrow(DocumentException::class, '3 rows have errors');
    expect(fn () => $this->imports->dryRun('items', csvFile([['code' => 'X', 'name' => 'Y']])))->toThrow(DocumentException::class, 'Missing columns: type, unit');
});

it('creates and updates by code, never by name, and logs the import', function () {
    Item::factory()->finished()->create(['code' => 'OLD-1', 'name' => 'Same name', 'stock_unit_id' => Unit::where('symbol', 'pcs')->value('id')]);
    $result = $this->imports->commit('items', csvFile([itemRow(['name' => 'Same name']), itemRow(['code' => 'OLD-1', 'name' => 'Renamed', 'selling_price' => '20'])]), 'items.csv');

    expect($result)->toBe(['creates' => 1, 'updates' => 1])
        ->and(Item::query()->where('code', 'GLV-1')->sole()->variants()->count())->toBe(1)
        ->and(Item::query()->where('code', 'OLD-1')->sole()->name)->toBe('Renamed')
        ->and(Item::query()->where('code', 'OLD-1')->sole()->default_selling_price)->toBe('20.0000')
        ->and(DB::table('master_imports')->sole())->type->toBe('items');

    $this->imports->commit('item_prices', csvFile([['code' => 'GLV-1', 'selling_price' => '13', 'purchase_cost' => '']]), 'prices.csv');
    expect(Item::query()->where('code', 'GLV-1')->sole()->default_selling_price)->toBe('13.0000');
    expect($this->imports->dryRun('item_prices', csvFile([['code' => 'NEW-9', 'selling_price' => '1', 'purchase_cost' => '']]))['errors'])->toBe(1);
});

it('rolls back the whole file when a row fails while saving', function () {
    Item::factory()->finished()->create(['code' => 'OLD-1', 'stock_unit_id' => Unit::where('symbol', 'pcs')->value('id')]);
    Unit::query()->create(['name' => 'Kilogram 2', 'symbol' => 'kg2', 'allows_decimal' => true, 'is_active' => true]);
    // The first row is fine; the second tries to change an existing item's stock unit.
    expect(fn () => $this->imports->commit('items', csvFile([itemRow(), itemRow(['code' => 'OLD-1', 'unit' => 'kg2'])]), 'items.csv'))
        ->toThrow(DocumentException::class, 'Line 3');
    expect(Item::query()->where('code', 'GLV-1')->exists())->toBeFalse()->and(DB::table('master_imports')->count())->toBe(0);
});

it('imports customers, vendors, employees, units and BOM lines', function () {
    $this->imports->commit('units', csvFile([['code' => 'dz', 'name' => 'Dozen', 'allows_decimal' => 'no']]), 'u.csv');
    expect(Unit::query()->where('symbol', 'dz')->sole()->allows_decimal)->toBeFalse();

    $this->imports->commit('customers', csvFile([['code' => 'CUS-9', 'name' => 'Hamburg', 'currency' => 'usd', 'company' => '', 'email' => 'a@example.com', 'phone' => '', 'country' => 'Germany',
        'billing_address' => '', 'payment_terms' => '', 'payment_days' => '30', 'credit_limit' => '5000', 'tax_status' => 'registered']]), 'c.csv');
    expect(Customer::query()->where('code', 'CUS-9')->sole())->currency_code->toBe('USD')->credit_limit->toBe('5000.00')->payment_days->toBe(30);
    // An existing customer's currency cannot change.
    expect($this->imports->dryRun('customers', csvFile([['code' => 'CUS-9', 'name' => 'Hamburg', 'currency' => 'EUR']]))['rows'][0]['errors'])->toHaveKey('currency');

    $this->imports->commit('vendors', csvFile([['code' => 'VEN-9', 'name' => 'Leather Co']]), 'v.csv');
    $this->imports->commit('employees', csvFile([['code' => 'EMP-9', 'name' => 'Ali', 'type' => 'salary', 'monthly_salary' => '40000', 'join_date' => '2025-01-01']]), 'e.csv');
    expect(Employee::query()->where('code', 'EMP-9')->sole()->monthly_salary)->toBe('40000.00');
    expect($this->imports->dryRun('employees', csvFile([['code' => 'EMP-8', 'name' => 'X', 'type' => 'salary', 'monthly_salary' => '']]))['rows'][0]['errors'])->toHaveKey('monthly_salary');

    $made = Item::factory()->finished()->create(['code' => 'BALL', 'can_make' => true]);
    Item::factory()->rawMaterial('pcs')->create(['code' => 'PANEL']);
    $this->imports->commit('bom_lines', csvFile([['item_code' => 'BALL', 'component_code' => 'PANEL', 'quantity' => '32', 'unit' => '', 'wastage_percent' => '2']]), 'b.csv');
    $bom = $made->boms()->sole();
    expect($bom->status)->toBe('draft')->and($bom->lines()->sole()->quantity)->toBe('32.0000');
});

it('works from the screen, with permissions per type', function () {
    Livewire::test(ImportScreen::class)->set('type', 'units')->set('file', UploadedFile::fake()->createWithContent('u.csv', "code,name,allows_decimal\nbx,Box,no\n"))
        ->call('check')->assertSet('plan.creates', 1)->call('import')->assertHasNoErrors();
    expect(Unit::query()->where('symbol', 'bx')->exists())->toBeTrue();
    $this->get(route('core.imports.template', ['items', 'csv']))->assertOk();

    // A user who may import but not create customers does not see that type.
    $this->actingAs(userWith(['imports.view', 'imports.create', 'units.create']));
    expect(array_keys($this->imports->available()))->toBe(['units']);
    $this->get(route('core.imports.template', ['customers', 'csv']))->assertNotFound();
    Livewire::test(ImportScreen::class)->set('type', 'customers')->set('file', UploadedFile::fake()->createWithContent('c.csv', "code,name,currency\nC,C,USD\n"))->call('check')->assertHasErrors('type');
    $this->actingAs(userWith(['imports.view']));
    Livewire::test(ImportScreen::class)->call('check')->assertForbidden();
    $this->actingAs(userWith([]));
    $this->get(route('core.imports'))->assertForbidden();
});
