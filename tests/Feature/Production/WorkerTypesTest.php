<?php

use App\Modules\Catalog\Livewire\Routes\Form as RouteForm;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Livewire\Contractors\Form as ContractorForm;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Livewire\WorkerRates\Index as WorkerRates;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\WageWork;
use App\Modules\Production\Models\WorkerRate;
use App\Modules\Production\Services\PtcCosting;
use App\Modules\Production\Services\Ptcs;
use App\Modules\Production\Services\PtcTransactions;
use App\Modules\Production\Services\WageWorks;
use App\Modules\Production\Services\Worker;
use Carbon\Carbon;
use Livewire\Livewire;

// Three kinds of piece workers: employees (wage rate), contractors (labour rate plus a
// commission per piece, both in the product cost) and makers (their own rate, no commission).
beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->day = Carbon::parse('2026-11-05');
    $this->cut = Stage::query()->firstOrCreate(['name' => 'Cutting'], ['sort_order' => 1]);
    $this->stitch = Stage::query()->firstOrCreate(['name' => 'Stitching'], ['sort_order' => 2]);
    $this->ball = Item::factory()->finished()->create(['code' => 'BALL']);
    $this->route = ProductionRoute::create(['item_id' => $this->ball->id, 'name' => 'Standard', 'is_default' => true]);
    $this->route->stages()->create(['stage_id' => $this->cut->id, 'sequence' => 1]);
    $this->route->stages()->create(['stage_id' => $this->stitch->id, 'sequence' => 2, 'wage_rate' => '100', 'contractor_rate' => '100', 'contractor_commission' => '10', 'maker_rate' => '95']);
    $leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEA']);
    $bom = app(BomService::class)->newVersion($this->ball);
    $bom->lines()->create(['component_item_id' => $leather->id, 'quantity' => '0.2', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => 0]);
    approver(BomService::class)->approve($bom);
    $this->cutter = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY]);
    $this->contractor = Contractor::factory()->create(['kind' => 'contractor']);
    $this->maker = Contractor::factory()->create(['kind' => 'maker']);
});

/** Approves a PTC of $qty balls, cuts them, and has $worker stitch $good of them; returns the PTC. */
function wtStitch(Worker $worker, string $qty = '10', ?string $good = null): Ptc
{
    $ptc = approver(Ptcs::class)->approve(app(Ptcs::class)->save(null, ['item_variant_id' => test()->ball->variants()->first()->id, 'planned_qty' => $qty, 'route_id' => test()->route->id, 'start_date' => '2026-11-05']));
    $tx = app(PtcTransactions::class);
    $s = $ptc->stages()->get()->keyBy(fn ($st) => $st->stage->name);
    $cutter = Worker::from('employee', test()->cutter->id, null);
    $tx->issueStage($ptc, $s['Cutting'], $qty, $cutter, test()->day);
    $tx->receiveStage($ptc, $s['Cutting'], $cutter, $qty, '0', test()->day);
    $tx->issueStage($ptc, $s['Stitching'], $qty, $worker, test()->day);
    $tx->receiveStage($ptc, $s['Stitching'], $worker, $good ?? $qty, '0', test()->day);

    return $ptc;
}

it('pays a contractor labour plus commission as one amount and costs the two apart', function () {
    $ptc = wtStitch(Worker::from('contractor', null, $this->contractor->id));

    $work = WageWork::query()->sole();
    expect($work->rate)->toBe('100.0000')->and($work->commission_rate)->toBe('10.0000')->and($work->amount)->toBe('1100.00');

    approver(WageWorks::class)->approve($work);
    $costs = app(PtcCosting::class)->byCategory($ptc);

    expect(app(Ledgers::class)->partyBalance($this->contractor))->toBe('-1100.00')
        ->and($costs['contractor'])->toBe('1000.00')
        ->and($costs['commission'])->toBe('100.00');
});

it('pays a maker the maker rate with no commission, and an employee the wage rate', function () {
    wtStitch(Worker::from('contractor', null, $this->maker->id));
    $work = WageWork::query()->sole();
    expect($work->rate)->toBe('95.0000')->and($work->commission_rate)->toBeNull()->and($work->amount)->toBe('950.00');

    $stitcher = Employee::factory()->create(['employee_type' => Employee::TYPE_WAGE]);
    wtStitch(Worker::from('employee', $stitcher->id, null));
    $emp = WageWork::query()->where('employee_id', $stitcher->id)->sole();
    expect($emp->rate)->toBe('100.0000')->and($emp->commission_rate)->toBeNull()->and($emp->amount)->toBe('1000.00');
});

it('uses a contractor\'s own rate and commission, and never a commission for a maker', function () {
    WorkerRate::query()->create(['worker_type' => 'contractor', 'contractor_id' => $this->contractor->id, 'stage_id' => $this->stitch->id, 'rate' => '90', 'commission' => '12', 'effective_from' => '2026-11-01']);
    WorkerRate::query()->create(['worker_type' => 'contractor', 'contractor_id' => $this->maker->id, 'stage_id' => $this->stitch->id, 'rate' => '93', 'commission' => '5', 'effective_from' => '2026-11-01']);

    wtStitch(Worker::from('contractor', null, $this->contractor->id));
    wtStitch(Worker::from('contractor', null, $this->maker->id));

    $c = WageWork::query()->where('contractor_id', $this->contractor->id)->sole();
    $m = WageWork::query()->where('contractor_id', $this->maker->id)->sole();
    expect([$c->rate, $c->commission_rate, $c->amount])->toBe(['90.0000', '12.0000', '1020.00'])
        ->and([$m->rate, $m->commission_rate, $m->amount])->toBe(['93.0000', null, '930.00']);
});

it('records no piece work for a maker when the stage has no maker rate', function () {
    $this->route->stages()->where('stage_id', $this->stitch->id)->update(['maker_rate' => null]);
    wtStitch(Worker::from('contractor', null, $this->maker->id));

    expect(WageWork::query()->count())->toBe(0);
});

it('saves commission and maker rate on a route, with no Done by choice', function () {
    Livewire::test(RouteForm::class, ['productionRoute' => $this->route->fresh()])
        ->assertDontSee('Done by')->assertSee('Commission')->assertSee('Maker rate')
        ->set('lines.1.contractor_commission', '12.5')->set('lines.1.maker_rate', '96')
        ->call('save')->assertHasNoErrors();

    $stitching = $this->route->fresh()->stages()->where('stage_id', $this->stitch->id)->sole();
    expect($stitching->contractor_commission)->toBe('12.5000')->and($stitching->maker_rate)->toBe('96.0000');

    Livewire::test(RouteForm::class, ['productionRoute' => $this->route->fresh()])
        ->set('lines.1.contractor_commission', '-1')->call('save')->assertHasErrors('lines.1.contractor_commission');
});

it('takes a commission only on a contractor\'s own rate, and the kind on the contractor form', function () {
    $rate = fn (int $contractorId, string $commission) => Livewire::test(WorkerRates::class)->call('create')
        ->set('worker_type', 'contractor')->set('contractor_id', $contractorId)->set('stage_id', $this->stitch->id)
        ->set('rate', '90')->set('commission', $commission)->set('effective_from', '2026-11-01')->call('save');

    $rate($this->contractor->id, '8')->assertHasNoErrors();
    expect(WorkerRate::query()->where('contractor_id', $this->contractor->id)->sole()->commission)->toBe('8.0000');
    $rate($this->maker->id, '5')->assertHasErrors('commission');

    Livewire::test(ContractorForm::class)->set('name', 'Outside Workshop')->set('kind', 'maker')->call('save')->assertHasNoErrors();
    Livewire::test(ContractorForm::class)->set('name', 'Bad')->set('kind', 'other')->call('save')->assertHasErrors('kind');
    expect(Contractor::query()->where('name', 'Outside Workshop')->sole()->isMaker())->toBeTrue();
});
