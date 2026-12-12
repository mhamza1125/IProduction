<?php

namespace App\Modules\Finance\Livewire\Budgets;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\BudgetControl;
use App\Modules\Finance\Services\Budgets;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\WithDataTable;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Budget versions per fiscal year, and the budget check setting (X6). */
#[Title('Budgets')]
class Index extends Component
{
    use WithDataTable;

    public bool $showForm = false;

    public ?int $copyFrom = null;

    public string $code = '';

    public string $name = '';

    public string $year_date = '';

    public string $control = 'off';

    public ?int $purchase_account_id = null;

    public function mount(Settings $settings, BudgetControl $control): void
    {
        $this->control = $control->mode();
        $this->purchase_account_id = $settings->get('finance.budget_purchase_account') ? (int) $settings->get('finance.budget_purchase_account') : null;
    }

    protected function sortable(): array
    {
        return ['year_start', 'code'];
    }

    public function create(?int $copyFrom = null): void
    {
        $this->resetValidation();
        $this->copyFrom = $copyFrom;
        $source = $copyFrom ? Budget::query()->find($copyFrom) : null;
        $this->code = '';
        $this->name = $source ? $source->name.' '.__('(revised)') : '';
        $this->year_date = ($source ? $source->year_start : now())->format('Y-m-d');
        $this->showForm = true;
    }

    public function save(Budgets $budgets): void
    {
        $this->authorize('budgets.create');
        $this->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\/-]+$/', Rule::unique('budgets', 'code')],
            'name' => ['required', 'string', 'max:100'],
            'year_date' => ['required', 'date_format:Y-m-d'],
        ], ['code.regex' => __('Use letters, numbers, dots, dashes or underscores.')]);
        try {
            $budget = $this->copyFrom
                ? $budgets->copy(Budget::query()->findOrFail($this->copyFrom), $this->code, $this->name)
                : $budgets->create($this->code, $this->name, Carbon::parse($this->year_date));
        } catch (DocumentException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }
        $this->showForm = false;
        $this->redirectRoute('finance.budgets.edit', $budget, navigate: true);
    }

    public function activate(int $id, Budgets $budgets): void
    {
        $this->authorize('budgets.edit');
        $budgets->activate(Budget::query()->findOrFail($id));
        $this->dispatch('toast', message: __('Budget made active for its year.'));
    }

    public function delete(int $id): void
    {
        $this->authorize('budgets.delete');
        $budget = Budget::query()->findOrFail($id);
        if ($budget->is_active) {
            $this->dispatch('toast', type: 'error', message: __('Make another version active first.'));

            return;
        }
        $budget->delete();
        $this->dispatch('toast', message: __('Budget deleted.'));
    }

    public function saveControl(Settings $settings): void
    {
        $this->authorize('budgets.edit');
        $this->validate([
            'control' => ['required', Rule::in(array_keys(BudgetControl::MODES))],
            'purchase_account_id' => ['nullable', Rule::exists('gl_accounts', 'id')->where('is_active', true)],
        ]);
        $settings->setMany(['finance.budget_control' => $this->control, 'finance.budget_purchase_account' => $this->purchase_account_id ?: null]);
        activity('settings')->event('updated')->withProperties(['budget_control' => $this->control, 'budget_purchase_account' => $this->purchase_account_id])->log('Changed the budget check');
        $this->dispatch('toast', message: __('Budget check saved.'));
    }

    public function render(): View
    {
        return view('finance::livewire.budgets.index', [
            'budgets' => $this->applySorting(Budget::query()->withCount('lines')
                ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))), 'year_start', 'desc')
                ->orderBy('code')->paginate($this->perPage),
            'accounts' => GlAccount::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
            'modes' => BudgetControl::MODES,
        ]);
    }
}
