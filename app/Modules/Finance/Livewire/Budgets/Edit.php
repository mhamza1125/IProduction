<?php

namespace App\Modules\Finance\Livewire\Budgets;

use App\Modules\Finance\Models\Budget;
use App\Modules\Finance\Models\BudgetLine;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\Budgets;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Budget lines by account (and dimension values) and month (X6). */
class Edit extends Component
{
    #[Locked]
    public Budget $budget;

    /** @var list<array<string, mixed>> account_id, dimension1_id, dimension2_id, m01..m12 */
    public array $rows = [];

    public string $name = '';

    public function mount(Budget $budget): void
    {
        $this->budget = $budget;
        $this->name = $budget->name;
        $this->rows = $budget->lines()->with('account')->get()->sortBy('account.code')->values()
            ->map(fn (BudgetLine $l) => ['account_id' => $l->gl_account_id, 'dimension1_id' => $l->dimension1_id, 'dimension2_id' => $l->dimension2_id]
                + array_map(fn ($v) => Decimal::isZero((string) $v) ? '' : Decimal::round((string) $v, 2), $l->only(BudgetLine::MONTHS)))->all();
        if ($this->rows === []) {
            $this->addRow();
        }
    }

    public function addRow(): void
    {
        $this->rows[] = ['account_id' => null, 'dimension1_id' => null, 'dimension2_id' => null] + array_fill_keys(BudgetLine::MONTHS, '');
    }

    public function removeRow(int $i): void
    {
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
    }

    /** Spreads a yearly total typed in the first month evenly over the twelve months. */
    public function spread(int $i): void
    {
        $total = (string) ($this->rows[$i]['m01'] ?? '');
        if (! is_numeric($total) || Decimal::compare($total, '0') <= 0) {
            return;
        }
        $each = Decimal::div($total, '12', 2);
        foreach (BudgetLine::MONTHS as $m) {
            $this->rows[$i][$m] = $each;
        }
        // The rounding difference goes to the last month, so the year adds up.
        $this->rows[$i]['m12'] = Decimal::sub($total, Decimal::mul($each, '11', 2), 2);
    }

    public function save(Budgets $budgets): void
    {
        $this->authorize('budgets.edit');
        $rules = ['name' => ['required', 'string', 'max:100'], 'rows' => ['array', 'max:2000'], 'rows.*.account_id' => ['required', 'integer'],
            'rows.*.dimension1_id' => ['nullable', 'integer'], 'rows.*.dimension2_id' => ['nullable', 'integer']];
        foreach (BudgetLine::MONTHS as $m) {
            $rules["rows.*.$m"] = ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'decimal:0,2'];
        }
        $this->validate($rules, [], ['rows.*.account_id' => 'account']);
        $keys = [];
        foreach ($this->rows as $i => $row) {
            $key = BudgetLine::key((int) $row['account_id'], ($row['dimension1_id'] ?? null) ? (int) $row['dimension1_id'] : null, ($row['dimension2_id'] ?? null) ? (int) $row['dimension2_id'] : null);
            if (isset($keys[$key])) {
                $this->addError("rows.$i.account_id", __('This account and dimensions are on another row.'));

                return;
            }
            $keys[$key] = true;
        }
        try {
            DB::transaction(function () use ($budgets, $keys) {
                $this->budget->update(['name' => trim($this->name)]);
                foreach ($this->rows as $row) {
                    $budgets->saveLine($this->budget, (int) $row['account_id'], ($row['dimension1_id'] ?? null) ? (int) $row['dimension1_id'] : null,
                        ($row['dimension2_id'] ?? null) ? (int) $row['dimension2_id'] : null, array_intersect_key($row, array_flip(BudgetLine::MONTHS)));
                }
                $this->budget->lines()->whereNotIn('line_key', array_keys($keys))->get()->each->delete();
            });
        } catch (DocumentException $e) {
            $this->addError('rows', $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('Budget saved.'));
    }

    public function render(): View
    {
        $total = '0';
        foreach ($this->rows as $row) {
            foreach (BudgetLine::MONTHS as $m) {
                $total = Decimal::add($total, is_numeric($row[$m] ?? null) ? (string) $row[$m] : '0');
            }
        }

        return view('finance::livewire.budgets.edit', [
            'months' => $this->budget->monthLabels(),
            'accounts' => GlAccount::query()->where('is_active', true)->whereNotIn('id', GlAccount::query()->whereNotNull('parent_id')->select('parent_id'))
                ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
            'dim1' => DimensionValue::query()->whereHas('dimension', fn ($d) => $d->where('slot', 1)->where('is_active', true))->where('is_active', true)->orderBy('code')->pluck('code', 'id'),
            'dim2' => DimensionValue::query()->whereHas('dimension', fn ($d) => $d->where('slot', 2)->where('is_active', true))->where('is_active', true)->orderBy('code')->pluck('code', 'id'),
            'total' => $total,
        ])->title($this->budget->code);
    }
}
