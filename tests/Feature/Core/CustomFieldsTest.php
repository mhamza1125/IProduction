<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Livewire\Settings\CustomFields as FieldsScreen;
use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\CustomFieldValue;
use App\Modules\Core\Services\CustomFields;
use App\Modules\People\Livewire\Customers as CustomerScreens;
use App\Modules\People\Models\Customer;
use App\Support\Imports\MasterImports;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->cf = app(CustomFields::class);
    $make = fn (array $a) => CustomField::query()->create($a + ['entity' => 'customer', 'is_active' => true]);
    $this->region = $make(['key' => 'region', 'label' => 'Region', 'type' => 'choice', 'options' => ['North', 'South'], 'show_in_list' => true, 'sort_order' => 1]);
    $this->since = $make(['key' => 'since', 'label' => 'Customer since', 'type' => 'date', 'sort_order' => 2]);
    $this->vip = $make(['key' => 'vip', 'label' => 'VIP', 'type' => 'boolean', 'sort_order' => 3]);
    $this->tags = $make(['key' => 'tags', 'label' => 'Tags', 'type' => 'multi_choice', 'options' => ['Leather', 'Textile', 'Sports'], 'sort_order' => 4]);
    $this->limit = $make(['key' => 'credit_note', 'label' => 'Agreed margin', 'type' => 'decimal', 'permission' => 'profit.view', 'sort_order' => 5]);
    $this->seats = $make(['key' => 'seats', 'label' => 'Stores', 'type' => 'number', 'is_required' => true, 'default_value' => '1', 'sort_order' => 6]);
    $this->cf->forget();
});

it('stores typed values, shows them and logs changes', function () {
    $c = Customer::factory()->create();
    $this->cf->save($c, ['region' => 'North', 'since' => '2020-05-01', 'vip' => true, 'tags' => ['Sports', 'Leather'], 'credit_note' => '12.5', 'seats' => '3']);
    $this->cf->forget();
    expect($this->cf->displayAll($c))->toBe(['Region' => 'North', 'Customer since' => '01-05-2020', 'VIP' => 'Yes', 'Tags' => 'Leather, Sports', 'Agreed margin' => '12.5', 'Stores' => '3'])
        ->and(CustomFieldValue::query()->where('custom_field_id', $this->since->id)->value('value_date')->format('Y-m-d'))->toBe('2020-05-01')
        ->and($this->cf->formValues('customer', $c)['tags'])->toBe(['Leather', 'Sports']);

    $this->cf->save($c, ['region' => 'South']);
    $log = Activity::query()->where('subject_id', $c->id)->where('description', 'Custom fields changed')->latest('id')->first();
    expect($log->properties['old'])->toBe(['Region' => 'North'])->and($log->properties['attributes'])->toBe(['Region' => 'South']);

    // Clearing deletes the value; a new record gets the defaults.
    $this->cf->save($c, ['region' => '']);
    expect(CustomFieldValue::query()->where('custom_field_id', $this->region->id)->exists())->toBeFalse()
        ->and($this->cf->formValues('customer', null)['seats'])->toBe('1');
});

it('hides restricted and inactive fields but keeps their data', function () {
    $c = Customer::factory()->create();
    $this->cf->save($c, ['credit_note' => '9', 'region' => 'North']);
    $clerk = userWith(['customers.view', 'customers.edit']);
    $this->actingAs($clerk);
    $this->cf->forget();
    expect($this->cf->fields('customer')->pluck('key')->all())->not->toContain('credit_note');
    $this->cf->save($c, ['credit_note' => '50', 'region' => 'South']); // not visible: ignored
    expect(CustomFieldValue::query()->where('custom_field_id', $this->limit->id)->value('value_number'))->toBe('9.000000');

    $this->actingAs(admin());
    $this->region->update(['is_active' => false]);
    $this->cf->forget();
    expect($this->cf->displayAll($c))->not->toHaveKey('Region')
        ->and(CustomFieldValue::query()->where('custom_field_id', $this->region->id)->value('value_string'))->toBe('South');
});

it('filters records by indexed values', function () {
    [$a, $b, $c] = Customer::factory()->count(3)->create()->all();
    $this->cf->save($a, ['region' => 'North', 'vip' => true, 'tags' => ['Leather'], 'seats' => '2']);
    $this->cf->save($b, ['region' => 'South', 'vip' => false, 'tags' => ['Leather', 'Sports'], 'seats' => '5']);
    $ids = function (array $f) {
        $q = Customer::query();
        $this->cf->filter($q, 'customer', $f);

        return $q->orderBy('id')->pluck('id')->all();
    };
    expect($ids(['region' => 'North']))->toBe([$a->id])
        ->and($ids(['vip' => '0']))->toBe([$b->id])
        ->and($ids(['tags' => 'Leather']))->toBe([$a->id, $b->id])
        ->and($ids(['tags' => 'Sports', 'seats' => '5']))->toBe([$b->id])
        ->and($ids([]))->toBe([$a->id, $b->id, $c->id]);
});

it('uses custom fields on the customer form, detail view, list and export', function () {
    Livewire::test(CustomerScreens\Form::class)->set('name', 'Field Co')->set('currency_code', base_currency())
        ->set('custom.seats', '')->set('custom.region', 'West')->call('save')->assertHasErrors(['custom.seats', 'custom.region']);
    Livewire::test(CustomerScreens\Form::class)->set('name', 'Field Co')->set('currency_code', base_currency())
        ->set('custom.seats', '4')->set('custom.region', 'North')->set('custom.tags', ['Textile'])->call('save')->assertHasNoErrors();
    $c = Customer::query()->where('name', 'Field Co')->sole();
    $this->cf->forget();
    expect($this->cf->displayAll($c)['Stores'])->toBe('4');
    $this->get(route('people.customers.show', $c))->assertOk()->assertSee('Customer since')->assertSee('Textile');
    Customer::factory()->create(['name' => 'Other Co']);
    Livewire::test(CustomerScreens\Index::class)->set('cf.region', 'North')->assertSee('Field Co')->assertDontSee('Other Co');
    Livewire::test(CustomerScreens\Index::class)->call('export', 'csv')->assertFileDownloaded();
});

it('imports custom field columns with the master import', function () {
    $columns = app(MasterImports::class)->columns(app(MasterImports::class)->type('customers'));
    expect($columns)->toHaveKey('cf_region')->toHaveKey('cf_tags');
    $existing = Customer::factory()->create(['code' => 'C-77'])->fresh();
    $cur = $existing->currency_code;
    $path = tempnam(sys_get_temp_dir(), 'cf').'.csv';
    file_put_contents($path, "code,name,currency,cf_region,cf_tags,cf_seats\nC-77,\"{$existing->name}\",{$cur},South,Leather;Sports,7\n");
    $plan = app(MasterImports::class)->dryRun('customers', $path);
    expect($plan['errors'])->toBe(0);
    app(MasterImports::class)->commit('customers', $path, 'c.csv');
    $this->cf->forget();
    expect($this->cf->formValues('customer', $existing))->toMatchArray(['region' => 'South', 'tags' => ['Leather', 'Sports'], 'seats' => '7']);

    file_put_contents($path, "code,name,currency,cf_region\nC-77,\"{$existing->name}\",{$cur},Mars\n");
    $plan = app(MasterImports::class)->dryRun('customers', $path);
    expect($plan['errors'])->toBe(1)->and($plan['rows'][0]['errors'])->toHaveKey('cf_region');
});

it('manages definitions with permissions', function () {
    Livewire::test(FieldsScreen::class)->set('entity', 'item')->call('create')->set('field.label', 'Grade')->set('field.key', 'grade')->set('field.type', 'choice')
        ->call('save')->assertHasErrors('optionsText');
    Livewire::test(FieldsScreen::class)->set('entity', 'item')->call('create')->set('field.label', 'Grade')->set('field.key', 'grade')->set('field.type', 'choice')
        ->set('optionsText', "A\nB\nA")->call('save')->assertHasNoErrors();
    $grade = CustomField::query()->where('entity', 'item')->sole();
    expect($grade->options)->toBe(['A', 'B']);
    Livewire::test(FieldsScreen::class)->set('entity', 'item')->call('create')->set('field.label', 'Dup')->set('field.key', 'grade')->call('save')->assertHasErrors('field.key');

    $item = Item::factory()->create();
    $this->cf->forget();
    $this->cf->save($item, ['grade' => 'A']);
    Livewire::test(FieldsScreen::class)->call('edit', $grade->id)->set('field.type', 'text')->call('save')->assertHasErrors('field.type');

    $this->actingAs(userWith(['custom_fields.view']));
    $this->get(route('core.settings.custom-fields'))->assertOk();
    Livewire::test(FieldsScreen::class)->call('create')->set('field.label', 'X')->set('field.key', 'x')->call('save')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('core.settings.custom-fields'))->assertForbidden();
});
