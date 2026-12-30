<?php

use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Reports\Livewire\Show;
use App\Modules\Reports\Services\DashboardData;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

// Live sites keep the cache in the database or Redis, where it refuses to rebuild PHP objects
// (cache.serializable_classes is false). The test suite's array store does not, so these
// screens are run twice on the database store: the second run reads what the first cached.
beforeEach(function () {
    seedBase();
    config(['cache.default' => 'database']);
    Cache::flush();
    $this->actingAs(admin());
});

it('shows the dashboard again from the cache on a database cache store', function () {
    MoneyAccount::query()->firstOrFail();
    $first = app(DashboardData::class)->for(auth()->user());
    $second = app(DashboardData::class)->for(auth()->user());

    expect($second)->toEqual($first);
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
});

it('pages through a report from the cache on a database cache store', function () {
    $filters = ['from' => '2026-07-01', 'to' => '2026-12-31', 'currency' => base_currency()];
    Livewire::test(Show::class, ['key' => 'trial-balance'])->set('filters', $filters)->assertOk()->assertSee('Total');
    Livewire::test(Show::class, ['key' => 'trial-balance'])->set('filters', $filters)->assertOk()->assertSee('Total');
});
