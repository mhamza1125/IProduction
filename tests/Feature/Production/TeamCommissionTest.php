<?php

use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Livewire\Employees\Form as EmployeeForm;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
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

// A wage employee can work under a contractor (team head): their piece work is recorded
// employee by employee, owed to the contractor with the stage commission, and kept out of payroll.
beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->day = Carbon::parse('2026-11-05');
    $this->stitch = Stage::query()->firstOrCreate(['name' => 'Stitching'], ['sort_order' => 2]);
    $this->ball = Item::factory()->finished()->create(['code' => 'BALL']);
    $this->route = ProductionRoute::create(['item_id' => $this->ball->id, 'name' => 'Standard', 'is_default' => true]);
    $this->route->stages()->create(['stage_id' => $this->stitch->id, 'sequence' => 1, 'wage_rate' => '40', 'contractor_rate' => '50', 'contractor_commission' => '5']);
    $leather = Item::factory()->rawMaterial('kg')->create(['code' => 'LEA']);
    $bom = app(BomService::class)->newVersion($this->ball);
    $bom->lines()->create(['component_item_id' => $leather->id, 'quantity' => '0.2', 'unit_id' => Unit::where('symbol', 'kg')->value('id'), 'wastage_percent' => 0]);
    approver(BomService::class)->approve($bom);
    $this->head = Contractor::factory()->create(['kind' => 'contractor', 'name' => 'Aslam Stitching']);
    $this->ali = Employee::factory()->create(['employee_type' => Employee::TYPE_WAGE, 'name' => 'Ali', 'team_contractor_id' => $this->head->id]);
    $this->bilal = Employee::factory()->create(['employee_type' => Employee::TYPE_WAGE, 'name' => 'Bilal', 'team_contractor_id' => $this->head->id]);
});

function tcStitch(Employee $worker, string $good, string $rejected = '0'): Ptc
{
    $qty = (string) ((int) $good + (int) $rejected);
    $ptc = approver(Ptcs::class)->approve(app(Ptcs::class)->save(null, ['item_variant_id' => test()->ball->variants()->first()->id, 'planned_qty' => $qty, 'route_id' => test()->route->id, 'start_date' => '2026-11-05']));
    $stage = $ptc->stages()->sole();
    $w = Worker::from('employee', $worker->id, null);
    app(PtcTransactions::class)->issueStage($ptc, $stage, $qty, $w, test()->day);
    app(PtcTransactions::class)->receiveStage($ptc, $stage, $w, $good, $rejected, test()->day, $rejected !== '0' ? 'Loose stitch' : null);

    return $ptc;
}

it('records team work per employee and owes it to the team head with the stage commission', function () {
    $ptc = tcStitch($this->ali, '10', '2');

    $work = WageWork::query()->sole();
    expect($work->employee_id)->toBe($this->ali->id)
        ->and($work->paid_to_contractor_id)->toBe($this->head->id)
        ->and($work->rate)->toBe('40.0000')                 // the employee's stage rate
        ->and($work->commission_rate)->toBe('5.0000')       // the stage commission, earned by the head
        ->and($work->amount)->toBe('450.00');               // good pieces only: 10 × (40 + 5)

    approver(WageWorks::class)->approve($work);
    $costs = app(PtcCosting::class)->byCategory($ptc);

    expect(app(Ledgers::class)->partyBalance($this->head))->toBe('-450.00')
        ->and(app(Ledgers::class)->partyBalance($this->ali))->toBe('0.00')
        ->and($costs['contractor'])->toBe('400.00')->and($costs['commission'])->toBe('50.00')
        ->and(app(WageWorks::class)->unpaidFor($this->ali, $this->day->copy()->endOfMonth()))->toHaveCount(0);   // never paid again by payroll
});

it('uses the team head\'s own commission for the stage when set, and keeps past entries when the team changes', function () {
    WorkerRate::query()->create(['worker_type' => 'contractor', 'contractor_id' => $this->head->id, 'stage_id' => $this->stitch->id, 'rate' => '50', 'commission' => '7', 'effective_from' => '2026-01-01', 'is_active' => true]);
    tcStitch($this->ali, '10');
    expect(WageWork::query()->sole()->commission_rate)->toBe('7.0000');

    $this->ali->update(['team_contractor_id' => null]);
    expect(WageWork::query()->sole()->paid_to_contractor_id)->toBe($this->head->id);

    tcStitch($this->ali, '5');
    $own = WageWork::query()->latest('id')->first();
    expect($own->paid_to_contractor_id)->toBeNull()->and($own->commission_rate)->toBeNull()->and($own->amount)->toBe('200.00');
});

it('prints a pay sheet for the contractor, employee by employee', function () {
    tcStitch($this->ali, '10');
    tcStitch($this->bilal, '4');
    WageWork::query()->get()->each(fn ($w) => approver(WageWorks::class)->approve($w));

    $this->get(route('production.pay-sheet', ['contractor' => $this->head, 'from' => '2026-11-01', 'to' => '2026-11-30']))
        ->assertOk()->assertSee('Contractor Pay Sheet')->assertSee('Ali')->assertSee('Bilal')->assertSee('Aslam Stitching')
        ->assertSee('450.00')->assertSee('180.00')->assertSee('630.00');

    $this->actingAs(userWith(['wage_work.view', 'wage_work.print']));
    $this->get(route('production.pay-sheet', ['contractor' => $this->head]))->assertForbidden();   // amounts need salary.view
    $this->actingAs(userWith(['wage_work.view', 'salary.view']));
    $this->get(route('production.pay-sheet', ['contractor' => $this->head]))->assertForbidden();
});

it('sets the team head on wage employees only, from active contractors that are not makers', function () {
    $maker = Contractor::factory()->create(['kind' => 'maker']);
    $emp = Employee::factory()->create(['employee_type' => Employee::TYPE_WAGE]);

    Livewire::test(EmployeeForm::class, ['employee' => $emp])->assertSee('Team head (contractor)')
        ->set('team_contractor_id', $maker->id)->call('save')->assertHasErrors('team_contractor_id')
        ->set('team_contractor_id', $this->head->id)->call('save')->assertHasNoErrors();
    expect($emp->fresh()->team_contractor_id)->toBe($this->head->id);

    Livewire::test(EmployeeForm::class, ['employee' => $emp->fresh()])->set('employee_type', Employee::TYPE_DAILY)->set('daily_rate', '1000')->call('save')->assertHasNoErrors();
    expect($emp->fresh()->team_contractor_id)->toBeNull();

    expect($this->head->fresh()->isInUse())->toBeTrue();   // heads a team: deactivate, never delete
});
