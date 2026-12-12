<?php

use App\Modules\Core\Livewire\Settings\Modules as ModulesScreen;
use App\Modules\Core\Services\Settings;
use App\Modules\Production\Livewire\Ptcs\Form as PtcForm;
use App\Modules\Reports\Services\Reports;
use App\Support\Documents\DocumentException;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\Modules;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs($this->admin = admin());
});

function edition(string $key): void
{
    modules()->setEnabled(config("editions.$key.modules"));
}

/** Route names of every sidebar link the user sees. */
function menuRoutes(): array
{
    return collect(app(ModuleRegistry::class)->navigationFor(auth()->user()))->flatten()->pluck('route')->all();
}

it('runs every module when nothing is chosen (existing installs)', function () {
    expect(modules()->enabled('production'))->toBeTrue()
        ->and(modules()->enabled('payroll'))->toBeTrue()
        ->and(modules()->edition())->toBe('manufacturing_payroll')
        ->and(modules()->enabled('finance'))->toBeTrue();
});

it('trading edition hides production and payroll menus, routes, reports and permissions', function () {
    edition('trading');

    expect(modules()->editionLabel())->toBe('Trading')
        ->and(menuRoutes())->toContain('sales.orders.index', 'purchasing.orders.index', 'delivery.invoices.index', 'finance.accounts.index')
        ->and(menuRoutes())->not->toContain('production.ptcs.index', 'payroll.runs.index', 'catalog.boms.index', 'core.stages.index');

    $this->get(route('production.ptcs.index'))->assertNotFound();
    $this->get(route('payroll.runs.index'))->assertNotFound();
    $this->get(route('catalog.boms.index'))->assertNotFound();
    $this->get(route('core.stages.index'))->assertNotFound();
    $this->get(route('core.settings.payroll'))->assertNotFound();
    $this->get(route('sales.orders.index'))->assertOk();

    // Reports of disabled modules are hidden and answer 404.
    $reports = app(Reports::class);
    expect($reports->find('ptc-status'))->toBeNull()
        ->and($reports->find('trial-balance'))->not->toBeNull()
        ->and($reports->forUser($this->admin)->flatten()->map->key()->all())->not->toContain('ptc-status');
    $this->get(route('reports.show', 'ptc-status'))->assertNotFound();

    // Permissions of disabled modules are denied, even to Super Admin; the role editor hides them.
    expect($this->admin->can('ptcs.create'))->toBeFalse()
        ->and($this->admin->can('boms.view'))->toBeFalse()
        ->and($this->admin->can('sales_orders.create'))->toBeTrue();
    $this->get(route('core.roles.create'))->assertOk()->assertDontSee('ptcs.create')->assertSee('sales_orders.create');
});

it('blocks actions of a disabled module', function () {
    $user = userWith(['ptcs.view', 'ptcs.create']);
    $this->actingAs($user);
    expect($user->can('ptcs.create'))->toBeTrue();

    edition('trading');
    expect($user->can('ptcs.create'))->toBeFalse();
    Livewire::test(PtcForm::class)->call('save')->assertForbidden();
});

it('manufacturing edition has production but not payroll', function () {
    edition('manufacturing');

    expect(modules()->edition())->toBe('manufacturing')
        ->and(menuRoutes())->toContain('production.ptcs.index', 'catalog.boms.index')
        ->and(menuRoutes())->not->toContain('payroll.runs.index');
    $this->get(route('production.ptcs.index'))->assertOk();
    $this->get(route('payroll.runs.index'))->assertNotFound();
    expect(app(Reports::class)->find('ptc-status'))->not->toBeNull()
        ->and(app(Reports::class)->find('loan-balances'))->toBeNull();
});

it('manufacturing + payroll edition has everything, and re-enabling needs no migration', function () {
    edition('trading');
    $this->get(route('payroll.runs.index'))->assertNotFound();

    edition('manufacturing_payroll');
    expect(modules()->editionLabel())->toBe('Manufacturing + Payroll');
    $this->get(route('payroll.runs.index'))->assertOk();
    $this->get(route('production.ptcs.index'))->assertOk();
});

it('checks dependencies and switches off modules whose dependency is off', function () {
    expect(fn () => modules()->setEnabled(['delivery']))->toThrow(DocumentException::class, 'needs');

    app(Settings::class)->set('modules.enabled', ['delivery', 'purchasing']);
    expect(modules()->enabled('delivery'))->toBeFalse()
        ->and(modules()->edition())->toBeNull()
        ->and(modules()->editionLabel())->toBe('Custom');
});

it('changes modules from the settings screen with settings.edit only', function () {
    Livewire::test(ModulesScreen::class)
        ->call('useEdition', 'trading')
        ->assertSet('enabled', ['purchasing', 'sales', 'delivery'])
        ->call('save')
        ->assertHasNoErrors();
    expect(modules()->edition())->toBe('trading');

    Livewire::test(ModulesScreen::class)->set('enabled', ['delivery'])->call('save')->assertHasErrors('enabled');
    Livewire::test(ModulesScreen::class)->set('enabled', ['nonsense'])->call('save')->assertHasErrors('enabled.0');

    $this->actingAs(userWith(['settings.view']));
    $this->get(route('core.settings.modules'))->assertOk()->assertSee('Trading');
    Livewire::test(ModulesScreen::class)->call('save')->assertForbidden();
});
