<?php

use App\Modules\Core\Livewire\AuditLog;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('caches the event filter as a plain array, so the page opens again from the cache', function () {
    seedBase();
    $this->actingAs(admin());
    activity()->event('exported')->log('Exported a report');

    Livewire::test(AuditLog::class)->assertOk()->assertSee('Exported');

    // The real cache stores do not restore objects (cache.serializable_classes is false).
    expect(Cache::get('audit-log.events'))->toBeArray()->toContain('exported');

    Livewire::test(AuditLog::class)->assertOk()->assertSee('Exported');
});
