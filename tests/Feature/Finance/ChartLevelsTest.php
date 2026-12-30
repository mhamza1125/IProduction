<?php

use App\Modules\Finance\Livewire\ChartOfAccounts\Index as ChartScreen;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\AccountTree;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * Stage 2 of docs/STANDARDIZATION.md: chart of accounts levels.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
});

it('seeds one top-level group per type with every other account under a group', function () {
    $roots = GlAccount::query()->whereNull('parent_id')->get();

    expect($roots->pluck('type')->sort()->values()->all())->toBe(collect(array_keys(GlAccount::TYPES))->sort()->values()->all())
        ->and($roots->every(fn ($a) => $a->is_group))->toBeTrue()
        ->and(GlAccount::system('cash')->is_group)->toBeTrue()
        ->and(GlAccount::system('banks')->is_group)->toBeTrue()
        ->and(GlAccount::system('rent')->load('parent')->parent->system_key)->toBe('expenses')
        ->and(GlAccount::query()->with('parent')->whereNotNull('parent_id')->get()->every(fn ($a) => $a->parent->is_group && $a->parent->type === $a->type))->toBeTrue();

    $bank = app(MoneyAccounts::class)->create(['name' => 'Meezan', 'type' => MoneyAccount::BANK, 'currency_code' => base_currency()]);
    expect($bank->load('glAccount')->glAccount->parent_id)->toBe(GlAccount::system('banks')->id);
});

it('keeps the tree sound: groups of the same type as parents, no loops, no postings on groups', function () {
    $group = GlAccount::query()->create(['code' => '6800', 'name' => 'Office', 'type' => 'expense', 'is_group' => true, 'parent_id' => GlAccount::system('expenses')->id]);
    $tea = GlAccount::query()->create(['code' => '6810', 'name' => 'Tea', 'type' => 'expense', 'parent_id' => $group->id]);

    expect(fn () => GlAccount::query()->create(['code' => '6820', 'name' => 'Under a ledger', 'type' => 'expense', 'parent_id' => $tea->id]))
        ->toThrow(DocumentException::class, 'not a group account');
    expect(fn () => GlAccount::query()->create(['code' => '4900', 'name' => 'Wrong type', 'type' => 'income', 'parent_id' => $group->id]))
        ->toThrow(DocumentException::class, 'same type');

    $sub = GlAccount::query()->create(['code' => '6850', 'name' => 'Sub group', 'type' => 'expense', 'is_group' => true, 'parent_id' => $group->id]);
    expect(fn () => $group->fill(['parent_id' => $sub->id])->save())->toThrow(DocumentException::class, 'under itself');
    expect(fn () => $group->fresh()->fill(['is_group' => false])->save())->toThrow(DocumentException::class, 'accounts under it');

    DB::transaction(fn () => app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-11-01'), base_currency(), 'Tea', null))
        ->debit($tea->fresh(), '300')->credit('owner_capital', '300')));
    expect(fn () => $tea->fresh()->fill(['is_group' => true])->save())->toThrow(DocumentException::class, 'has postings');
    expect(fn () => DB::transaction(fn () => app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-11-01'), base_currency(), 'x', null))
        ->debit($group->fresh(), '1')->credit('owner_capital', '1'))))->toThrow(DocumentException::class, 'group account');

    expect(GlAccount::query()->postable()->pluck('id'))->toContain($tea->id)->not->toContain($group->id)->not->toContain(GlAccount::system('cash')->id);
});

it('orders the tree and adds amounts up into every group above', function () {
    $group = GlAccount::query()->create(['code' => '6800', 'name' => 'Office', 'type' => 'expense', 'is_group' => true, 'parent_id' => GlAccount::system('expenses')->id]);
    $tea = GlAccount::query()->create(['code' => '6810', 'name' => 'Tea', 'type' => 'expense', 'parent_id' => $group->id]);
    $rent = GlAccount::system('rent');
    $tree = app(AccountTree::class);
    $all = GlAccount::query()->get();

    $rows = collect($tree->ordered($all));
    $position = fn (GlAccount $a) => $rows->search(fn ($r) => $r['account']->id === $a->id);
    expect($rows->firstWhere('account.id', $tea->id)['depth'])->toBe(2)
        ->and($position($group))->toBeLessThan($position($tea))
        ->and($position(GlAccount::system('expenses')))->toBeLessThan($position($group));

    $totals = $tree->rollUp($all, [$tea->id => ['b' => '300.00'], $rent->id => ['b' => '700.00']]);
    expect($totals[$group->id]['b'])->toBe('300.00')
        ->and($totals[GlAccount::system('expenses')->id]['b'])->toBe('1000.00');
});

it('shows the chart as a tree with group totals, and saves a group with accounts under it', function () {
    DB::transaction(fn () => app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-11-01'), base_currency(), 'Rent', null))
        ->debit('rent', '700')->credit('owner_capital', '700')));

    Livewire::test(ChartScreen::class)
        ->assertSee('Expenses')->assertSee('700.00')
        ->call('create')->set('accountType', 'expense')->set('code', '6800')->set('name', 'Office')->set('is_group', true)
        ->set('parent_id', GlAccount::system('expenses')->id)->call('save')->assertHasNoErrors();

    $office = GlAccount::query()->where('code', '6800')->sole();
    expect($office->is_group)->toBeTrue();

    Livewire::test(ChartScreen::class)->call('create')->set('accountType', 'income')->set('code', '4950')->set('name', 'Wrong')
        ->set('parent_id', $office->id)->call('save')->assertHasErrors('parent_id');
});
