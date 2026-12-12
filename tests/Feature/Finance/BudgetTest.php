<?php

use App\Modules\Core\Services\FiscalYear;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Livewire\Budgets as Screens;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\Dimension;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\BudgetControl;
use App\Modules\Finance\Services\Budgets;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\People\Models\Vendor;
use App\Modules\Reports\Definitions\Finance\BudgetVsActual;
use App\Support\Documents\Approvals;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\WorkflowWarnings;
use App\Support\Imports\MasterImports;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->budgets = app(Budgets::class);
    $this->utilities = GlAccount::system('utilities');
    $this->vendor = Vendor::factory()->create();
    $this->start = app(FiscalYear::class)->start(Carbon::parse('2026-08-15'));
    $this->budget = $this->budgets->create('FY-A', 'Original', $this->start);
    $this->budgets->saveLine($this->budget, $this->utilities->id, null, null, array_fill_keys(['m01', 'm02', 'm03', 'm04', 'm05', 'm06', 'm07', 'm08', 'm09', 'm10', 'm11', 'm12'], '10000'));
});

function budgetExpense(string $amount, string $date): Expense
{
    return app(MoneyMovements::class)->saveExpense(null, ['expense_date' => $date, 'expense_account_id' => test()->utilities->id, 'vendor_id' => test()->vendor->id, 'amount' => $amount]);
}

function monthDate(int $index, int $day = 10): string
{
    return test()->start->addMonthsNoOverflow($index - 1)->setDay($day)->toDateString();
}

it('keeps versions per fiscal year with one active', function () {
    expect($this->budget->is_active)->toBeTrue()->and($this->budget->year_start->toDateString())->toBe($this->start->toDateString());
    $v2 = $this->budgets->copy($this->budget, 'FY-B', 'Revised');
    expect($v2->is_active)->toBeFalse()->and($v2->lines()->count())->toBe(1)->and($v2->lines()->first()->m05)->toBe('10000.00');
    $this->budgets->activate($v2);
    expect($this->budget->fresh()->is_active)->toBeFalse()->and($this->budgets->active($this->start->addMonths(3))->id)->toBe($v2->id);
    expect(fn () => $this->budgets->create('FY-A', 'Dup', $this->start))->toThrow(DocumentException::class);
    expect(fn () => $this->budgets->saveLine($this->budget, GlAccount::query()->whereNotNull('parent_id')->value('parent_id'), null, null, []))->toThrow(DocumentException::class, 'group');
    expect(fn () => $this->budgets->saveLine($this->budget, $this->utilities->id, null, null, ['m01' => '-5']))->toThrow(DocumentException::class);
});

it('compares budget and actual by month and year to date, with drill-down', function () {
    app(MoneyMovements::class)->postExpense(approver(DocumentWorkflow::class)->approve(budgetExpense('4000', monthDate(1))));
    app(MoneyMovements::class)->postExpense(approver(DocumentWorkflow::class)->approve(budgetExpense('12500', monthDate(2))));
    $row = collect(app(BudgetVsActual::class)->rows(['budget' => (string) $this->budget->id, 'month' => '2']))->sole();
    expect($row)->toMatchArray(['m_budget' => '10000.00', 'm_actual' => '12500.00', 'm_variance' => '2500.00', 'm_pct' => '125.0%',
        'y_budget' => '20000.00', 'y_actual' => '16500.00', 'y_variance' => '-3500.00', 'y_pct' => '82.5%'])
        ->and($row['url'])->toContain('type=gl')->toContain('id='.$this->utilities->id);
});

it('budgets by dimension value', function () {
    $dim = Dimension::query()->create(['slot' => 1, 'name' => 'Department']);
    $stitch = DimensionValue::query()->create(['dimension_id' => $dim->id, 'code' => 'STITCH', 'name' => 'Stitching']);
    $this->budgets->saveLine($this->budget, $this->utilities->id, $stitch->id, null, ['m01' => '3000']);
    expect($this->budget->lines()->count())->toBe(2);
    $row = collect(app(BudgetVsActual::class)->rows(['budget' => (string) $this->budget->id, 'month' => '1', 'dimension1' => (string) $stitch->id]))->sole();
    expect($row['m_budget'])->toBe('3000.00')->and($row['m_actual'])->toBe('0.00');
});

it('warns or requires an override when spending goes over budget', function () {
    $settings = app(Settings::class);
    $control = app(BudgetControl::class);
    $big = budgetExpense('15000', monthDate(1));
    expect($control->overBudget($big))->toBeNull(); // off by default

    $settings->set('finance.budget_control', 'warn');
    expect($control->overBudget($big))->toContain('over the')->toContain('5,000.00');
    expect($control->overBudget(budgetExpense('9000', monthDate(1))))->toBeNull();
    app(MoneyMovements::class)->postExpense(approver(DocumentWorkflow::class)->approve($big));
    expect(WorkflowWarnings::pull())->toHaveCount(1); // the same warning on approve and post shows once

    $settings->set('finance.budget_control', 'approval');
    $next = budgetExpense('1000', monthDate(1));
    $this->actingAs(userWith(['expenses.approve'])); // an approver without budget override
    expect(fn () => app(DocumentWorkflow::class)->approve($next))->toThrow(DocumentException::class, 'budget override');
    $boss = userWith(['expenses.approve', 'budgets.override']);
    $this->actingAs($boss);
    $next = app(DocumentWorkflow::class)->approve($next);
    $this->actingAs(admin());
    app(MoneyMovements::class)->postExpense($next); // approved by a user with override: posts
    expect($next->fresh()->isPosted())->toBeTrue();

    // Without approval for the type, posting itself needs the override.
    app(Approvals::class)->set('expense', false);
    $direct = budgetExpense('500', monthDate(1));
    $clerk = userWith(['expenses.post']);
    $this->actingAs($clerk);
    expect(fn () => app(MoneyMovements::class)->postExpense($direct))->toThrow(DocumentException::class, 'budget override');
});

it('imports budget lines with a dry run', function () {
    $path = tempnam(sys_get_temp_dir(), 'bud').'.csv';
    $months = implode(',', array_map(fn ($i) => sprintf('m%02d', $i), range(1, 12)));
    file_put_contents($path, "budget,account,dimension1,dimension2,{$months}\n"
        ."FY-A,{$this->utilities->code},,,".implode(',', array_fill(0, 12, '2000'))."\n"
        .'FY-A,'.GlAccount::system('rent')->code.',,,'.implode(',', array_fill(0, 12, '5000'))."\n"
        ."NOPE,9999,,,-1,,,,,,,,,,,\n");
    $plan = app(MasterImports::class)->dryRun('budget_lines', $path);
    expect($plan['updates'])->toBe(1)->and($plan['creates'])->toBe(1)->and($plan['errors'])->toBe(1)
        ->and(array_keys($plan['rows'][2]['errors']))->toContain('budget', 'account', 'm01');
    expect(fn () => app(MasterImports::class)->commit('budget_lines', $path, 'b.csv'))->toThrow(DocumentException::class);
    file_put_contents($path, implode("\n", array_slice(explode("\n", (string) file_get_contents($path)), 0, 3))."\n");
    app(MasterImports::class)->commit('budget_lines', $path, 'b.csv');
    expect($this->budget->lines()->count())->toBe(2)->and($this->budget->lines()->where('gl_account_id', $this->utilities->id)->value('m03'))->toBe('2000.00');
});

it('manages budgets on screen with permissions', function () {
    Livewire::test(Screens\Index::class)->call('create')->set('code', 'FY-C')->set('name', 'Next year')->set('year_date', $this->start->addYear()->toDateString())
        ->call('save')->assertHasNoErrors()->assertRedirect();
    $c = Budget::query()->where('code', 'FY-C')->sole();
    expect($c->is_active)->toBeTrue();
    Livewire::test(Screens\Edit::class, ['budget' => $c])->set('rows.0.account_id', $this->utilities->id)->set('rows.0.m01', '1200')->call('spread', 0)
        ->assertSet('rows.0.m12', '100.00')->call('save')->assertHasNoErrors();
    expect($c->lines()->sole()->sumMonths())->toBe('1200.00');
    Livewire::test(Screens\Edit::class, ['budget' => $c])->call('addRow')->set('rows.1.account_id', $this->utilities->id)->call('save')->assertHasErrors('rows.1.account_id');
    Livewire::test(Screens\Index::class)->set('control', 'warn')->call('saveControl')->assertHasNoErrors();
    expect(app(BudgetControl::class)->mode())->toBe('warn');

    $this->actingAs(userWith(['budgets.view']));
    $this->get(route('finance.budgets.edit', $c))->assertOk();
    Livewire::test(Screens\Edit::class, ['budget' => $c])->call('save')->assertForbidden();
    Livewire::test(Screens\Index::class)->call('activate', $this->budget->id)->assertForbidden();
    $this->actingAs(userWith([]))->get(route('finance.budgets.index'))->assertForbidden();
});
