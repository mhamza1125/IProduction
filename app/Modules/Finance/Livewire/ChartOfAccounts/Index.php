<?php

namespace App\Modules\Finance\Livewire\ChartOfAccounts;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\AccountTree;
use App\Modules\Finance\Services\Ledgers;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Chart of accounts')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: '')]
    public string $type = '';

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $accountType = 'expense';

    public ?int $parent_id = null;

    public string $description = '';

    public string $term = 'current';

    public bool $is_active = true;

    public bool $is_group = false;

    protected function sortable(): array
    {
        return ['code', 'name', 'type'];
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'code', 'name', 'parent_id', 'description', 'is_active', 'term', 'is_group');
        $this->accountType = $this->type !== '' ? $this->type : 'expense';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $account = GlAccount::query()->findOrFail($id);
        $this->resetValidation();
        $this->editingId = $account->id;
        $this->code = $account->code;
        $this->name = $account->name;
        $this->accountType = $account->type;
        $this->parent_id = $account->parent_id;
        $this->description = (string) $account->description;
        $this->term = $account->term ?? 'current';
        $this->is_active = $account->is_active;
        $this->is_group = $account->is_group;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize($this->editingId ? 'chart_of_accounts.edit' : 'chart_of_accounts.create');

        $data = $this->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('gl_accounts', 'code')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:150'],
            'accountType' => ['required', Rule::in(array_keys(GlAccount::TYPES))],
            'parent_id' => ['nullable', Rule::exists('gl_accounts', 'id')->whereNull('deleted_at')->where('is_group', true), Rule::notIn([$this->editingId])],
            'description' => ['nullable', 'string', 'max:500'],
            'term' => ['required', Rule::in(array_keys(GlAccount::TERMS))],
            'is_active' => ['boolean'],
            'is_group' => ['boolean'],
        ]);

        try {
            ($this->editingId ? GlAccount::query()->findOrFail($this->editingId) : new GlAccount)->fill([
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $data['accountType'],
                'term' => in_array($data['accountType'], ['asset', 'liability', 'clearing'], true) ? $data['term'] : null,
                'parent_id' => $data['parent_id'],
                'description' => $data['description'] ?: null,
                'is_active' => $data['is_active'],
                'is_group' => $data['is_group'],
            ])->save();
        } catch (DocumentException $e) {
            $this->addError('parent_id', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->dispatch('toast', message: __('Account saved.'));
    }

    public function delete(int $id): void
    {
        $this->authorize('chart_of_accounts.delete');

        try {
            GlAccount::query()->findOrFail($id)->delete();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    /**
     * @return Builder<GlAccount>
     */
    private function query(): Builder
    {
        return $this->applySearch(
            GlAccount::query()->with('parent:id,code,name')->when($this->type !== '', fn ($q) => $q->where('type', $this->type)),
            ['code', 'name'],
        );
    }

    protected function exportPermission(): string
    {
        return 'chart_of_accounts.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('code');
    }

    protected function exportColumns(): array
    {
        $parents = GlAccount::query()->pluck('parent_id', 'id')->all();
        $level = function (GlAccount $a) use ($parents): int {
            for ($n = 1, $p = $a->parent_id; $p !== null && $n < 50; $p = $parents[$p] ?? null) {
                $n++;
            }

            return $n;
        };

        return [
            'Code' => 'code',
            'Name' => 'name',
            'Level' => $level,
            'Group' => fn (GlAccount $a) => $a->is_group ? 'Yes' : 'No',
            'Type' => fn (GlAccount $a) => GlAccount::TYPES[$a->type] ?? $a->type,
            'Parent' => fn (GlAccount $a) => $a->parent?->code,
            'Control' => fn (GlAccount $a) => $a->is_control ? 'Yes' : 'No',
            'System' => fn (GlAccount $a) => $a->system_key ? 'Yes' : 'No',
            'Active' => fn (GlAccount $a) => $a->is_active ? 'Yes' : 'No',
        ];
    }

    public function render(): View
    {
        // The tree (with group totals) unless searching, which lists matching accounts flat.
        $tree = $this->search === '';
        $showBalances = auth()->user()?->can('ledgers.view') && auth()->user()->can('profit.view') && auth()->user()->can('bank_balance.view');
        $rows = $totals = [];
        if ($tree) {
            $all = GlAccount::query()->when($this->type !== '', fn ($q) => $q->where('type', $this->type))->get();
            $rows = app(AccountTree::class)->ordered($all);
            if ($showBalances) {
                $own = array_map(fn ($b) => ['balance' => $b], app(Ledgers::class)->baseBalancesByAccount());
                $totals = app(AccountTree::class)->rollUp(GlAccount::query()->get(['id', 'parent_id']), $own);
            }
        }

        return view('finance::livewire.chart-of-accounts.index', [
            'tree' => $tree,
            'rows' => $rows,
            'totals' => $totals,
            'showBalances' => $showBalances,
            'accounts' => $tree ? null : $this->applySorting($this->query(), 'code')->paginate($this->perPage),
            'types' => GlAccount::TYPES,
            'parents' => GlAccount::query()->where('is_group', true)->where('type', $this->accountType)->orderBy('code')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (GlAccount $a) => [$a->id => $a->code.' '.$a->name]),
        ]);
    }
}
