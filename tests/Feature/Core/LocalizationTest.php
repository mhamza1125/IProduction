<?php

use App\Modules\Core\Livewire\Settings\Company;
use App\Modules\Core\Services\Settings;
use App\Support\Localization;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    config(['app.extra_locales' => ['xx', 'ar']]);
    // A test language with a few strings translated.
    app('translator')->addLines(['*.Dashboard' => 'Tablero XX', '*.Profile' => 'Perfil XX', '*.Sales Orders' => 'Pedidos XX'], 'xx');
});

it('runs in English by default and identically to the source text', function () {
    $this->actingAs(admin());
    $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard')->assertSee('dir="ltr"', false)->assertSee('lang="en"', false);
    expect(__('Sales Orders'))->toBe('Sales Orders');
});

it('shows the translated strings for a user who picks another language', function () {
    $user = admin();
    $this->actingAs($user)->put(route('profile.language'), ['locale' => 'xx'])->assertRedirect();
    expect($user->fresh()->locale)->toBe('xx');

    $this->get(route('dashboard'))->assertOk()->assertSee('Tablero XX')->assertSee('Pedidos XX')->assertSee('lang="xx"', false);
    // Strings without a translation fall back to English.
    $this->get(route('profile'))->assertSee('Perfil XX')->assertSee('Password');

    $this->put(route('profile.language'), ['locale' => 'zz'])->assertSessionHasErrors('locale');
});

it('uses the company default language, and right-to-left layout for RTL languages', function () {
    app(Settings::class)->set('regional.locale', 'ar');
    $this->actingAs(admin());
    $this->get(route('dashboard'))->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false);
    expect(Localization::direction('ur'))->toBe('rtl')->and(Localization::direction('en'))->toBe('ltr');

    Livewire::test(Company::class)->set('locale', 'xx')->call('save')->assertHasNoErrors();
    expect(app(Settings::class)->get('regional.locale'))->toBe('xx');
    Livewire::test(Company::class)->set('locale', 'nope')->call('save')->assertHasErrors('locale');
});

it('writes a translation catalog of every wrapped string', function () {
    $path = sys_get_temp_dir().'/catalog-'.uniqid().'.json';
    File::put($path, json_encode(['Dashboard' => 'Tablero', 'Gone string' => 'Old']));
    $this->artisan('lang:catalog', ['locale' => 'xx', '--path' => $path])->assertSuccessful();
    $catalog = json_decode(File::get($path), true);
    expect($catalog['Dashboard'])->toBe('Tablero')
        ->and($catalog)->toHaveKey('Sales Orders')->and($catalog['Sales Orders'])->toBe('')
        ->and($catalog)->toHaveKey('Gone string');
    $this->artisan('lang:catalog', ['locale' => 'xx', '--path' => $path, '--prune' => true])->assertSuccessful();
    expect(json_decode(File::get($path), true))->not->toHaveKey('Gone string');
    File::delete($path);
});
