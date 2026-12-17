<?php

use App\Models\User;
use App\Modules\Sales\Services\Planning;
use App\Support\Decimal;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\VolumeSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/*
 * Performance regression guards (P19). Timings depend on the machine, so these
 * check what makes pages slow as data grows: the number of queries must not
 * grow with the number of rows, and the SQL shortcuts must agree with the
 * business rules they replace. Timings at volume: php artisan perf:seed / perf:measure (docs/STATUS.md).
 */

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoDataSeeder::class);
    $this->actingAs(User::query()->where('email', 'manager@demo.test')->firstOrFail());
});

function queriesFor(string $url): int
{
    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });
    test()->get($url)->assertOk();
    app('events')->forget(QueryExecuted::class);

    return $count;
}

function addVolume(float $scale): void
{
    $seeder = app(VolumeSeeder::class);
    $seeder->scale = $scale;
    $seeder->__invoke();
    Artisan::call('stock:rebuild-balances');
}

it('counts short order lines in SQL exactly as the planning picture does', function () {
    addVolume(0.002);
    $planning = app(Planning::class);
    $byPicture = $planning->openLines()->filter(fn ($r) => Decimal::compare($r['shortfall'], '0') > 0)->count();

    expect($planning->shortLinesCount())->toBe($byPicture)->and($byPicture)->toBeGreaterThan(0);

    // The paged list shows the same lines, in the same order, as the full list.
    $all = $planning->openLines();
    $page = $planning->openLinesPage(null, null, 10);
    expect($page->total())->toBe($all->count())
        ->and($page->getCollection()->map(fn ($r) => [$r['line']->id, $r['free'], $r['reserved'], $r['shortfall']])->all())
        ->toBe($all->take(10)->map(fn ($r) => [$r['line']->id, $r['free'], $r['reserved'], $r['shortfall']])->values()->all());
});

it('keeps the heavy screens at a fixed number of queries as the data grows', function () {
    $urls = ['/sales/planning', '/dashboard', '/inventory/movements?q=a', '/inventory/movements', '/sales/orders', '/catalog/items', '/reports/receivables'];
    array_map(fn ($u) => queriesFor($u), $urls); // warm up: the first request loads settings and permissions
    $before = array_map(fn ($u) => queriesFor($u), $urls);

    addVolume(0.004); // 16 items, 80 variants, 200 orders, 2,000 movements: every page is full
    $after = array_map(fn ($u) => queriesFor($u), $urls);

    // An N+1 adds a query per row (25+ per page). A few more are allowed: eager loading
    // a polymorphic source costs one query per document type on the page, not per row.
    foreach ($urls as $i => $url) {
        expect($after[$i])->toBeLessThanOrEqual($before[$i] + 3, "{$url}: {$before[$i]} queries before, {$after[$i]} after adding volume");
    }
});

it('only seeds volume into a database named *_perf', function () {
    $this->artisan('perf:seed', ['--scale' => '0.001'])->assertFailed();
    $this->artisan('perf:seed', ['--scale' => '0.001'])->expectsOutputToContain('_perf');
});
