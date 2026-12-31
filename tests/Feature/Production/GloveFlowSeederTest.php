<?php

use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Models\Contractor;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\WageWork;
use Database\Seeders\GloveFlowSeeder;

// The test-flow seeder runs the whole parts flow on a company with only the base data, once.
it('loads the glove parts flow end to end, and only once', function () {
    seedBase();
    $this->actingAs(admin());

    $this->seed(GloveFlowSeeder::class);

    expect(Ptc::query()->where('notes', 'Test flow')->where('status', 'completed')->count())->toBe(4)
        ->and(WageWork::query()->where('status', 'pending')->count())->toBe(0)
        ->and(app(Ledgers::class)->partyBalance(Contractor::query()->where('name', 'like', 'Aslam%')->sole()))->toBe('-4500.00');

    $this->seed(GloveFlowSeeder::class);
    expect(Ptc::query()->where('notes', 'Test flow')->count())->toBe(4);
});
