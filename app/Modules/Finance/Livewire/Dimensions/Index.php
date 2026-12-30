<?php

namespace App\Modules\Finance\Livewire\Dimensions;

use App\Modules\Finance\Models\Dimension;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Up to two analytic dimensions, their values, and the accounts that need them (P11).
 */
#[Title('Dimensions')]
class Index extends Component
{
    /** @var array<int, array{name: string, is_active: bool}> slot => dimension */
    public array $dims = [1 => ['name' => '', 'is_active' => false], 2 => ['name' => '', 'is_active' => false]];

    /** @var array<int, list<int|string>> slot => account ids that need a value */
    public array $required = [1 => [], 2 => []];

    public bool $showValue = false;

    #[Locked]
    public ?int $valueId = null;

    public int $value_slot = 1;

    public string $value_code = '';

    public string $value_name = '';

    public bool $value_active = true;

    public function mount(): void
    {
        foreach (Dimension::query()->get() as $d) {
            $this->dims[$d->slot] = ['name' => $d->name, 'is_active' => $d->is_active];
        }
        foreach ([1, 2] as $slot) {
            $this->required[$slot] = GlAccount::query()->where('requires_dimension'.$slot, true)->pluck('id')->all();
        }
    }

    public function saveDimensions(): void
    {
        $this->authorize('dimensions.edit');
        $this->validate([
            'dims.*.name' => ['nullable', 'string', 'max:60', 'required_if_accepted:dims.*.is_active'],
            'dims.*.is_active' => ['boolean'],
            'required.*' => ['array'],
            'required.*.*' => ['integer', Rule::exists('gl_accounts', 'id')],
        ], [], ['dims.*.name' => 'name']);
        DB::transaction(function () {
            foreach ([1, 2] as $slot) {
                $name = trim((string) ($this->dims[$slot]['name'] ?? ''));
                if ($name === '' && ! Dimension::query()->where('slot', $slot)->exists()) {
                    continue;
                }
                Dimension::query()->updateOrCreate(['slot' => $slot], ['name' => $name ?: __('Dimension :n', ['n' => $slot]), 'is_active' => (bool) $this->dims[$slot]['is_active']]);
                GlAccount::query()->where('requires_dimension'.$slot, true)->update(['requires_dimension'.$slot => false]);
                GlAccount::query()->whereIn('id', array_map('intval', $this->required[$slot] ?? []))->update(['requires_dimension'.$slot => true]);
            }
            activity('settings')->event('updated')->withProperties(['attributes' => ['dimensions' => $this->dims, 'required' => $this->required]])->log('Changed dimensions');
        });
        $this->dispatch('toast', message: __('Dimensions saved.'));
    }

    public function createValue(int $slot): void
    {
        $this->resetValidation();
        $this->reset('valueId', 'value_code', 'value_name', 'value_active');
        $this->value_slot = $slot === 2 ? 2 : 1;
        $this->showValue = true;
    }

    public function editValue(int $id): void
    {
        $v = DimensionValue::query()->with('dimension')->findOrFail($id);
        $this->resetValidation();
        $this->valueId = $v->id;
        $this->value_slot = $v->dimension->slot;
        $this->value_code = $v->code;
        $this->value_name = $v->name;
        $this->value_active = $v->is_active;
        $this->showValue = true;
    }

    public function saveValue(): void
    {
        $this->authorize($this->valueId ? 'dimensions.edit' : 'dimensions.create');
        $dim = Dimension::query()->where('slot', $this->value_slot)->first();
        if ($dim === null) {
            $this->addError('value_code', __('Name and save the dimension first.'));

            return;
        }
        $data = $this->validate([
            'value_code' => ['required', 'string', 'max:30', Rule::unique('dimension_values', 'code')->where('dimension_id', $dim->id)->ignore($this->valueId)],
            'value_name' => ['required', 'string', 'max:100'],
            'value_active' => ['boolean'],
        ], [], ['value_code' => 'code', 'value_name' => 'name']);
        ($this->valueId ? DimensionValue::query()->findOrFail($this->valueId) : new DimensionValue(['dimension_id' => $dim->id]))
            ->fill(['code' => $data['value_code'], 'name' => $data['value_name'], 'is_active' => $data['value_active']])->save();
        $this->showValue = false;
        $this->dispatch('toast', message: __('Saved.'));
    }

    public function deleteValue(int $id): void
    {
        $this->authorize('dimensions.delete');
        $v = DimensionValue::query()->findOrFail($id);
        $usedElsewhere = $v->isUsed() || collect(['customers', 'vendors', 'employees', 'items', 'journal_voucher_lines'])
            ->contains(fn ($t) => DB::table($t)->where('dimension1_id', $v->id)->orWhere('dimension2_id', $v->id)->exists());
        if ($usedElsewhere) {
            $this->dispatch('toast', type: 'error', message: __('This value is in use: deactivate it instead.'));

            return;
        }
        $v->delete();
        $this->dispatch('toast', message: __('Deleted.'));
    }

    public function render(): View
    {
        return view('finance::livewire.dimensions.index', [
            'saved' => Dimension::query()->with('values')->get()->keyBy('slot'),
            'accounts' => GlAccount::query()->postable()->whereIn('type', ['income', 'cost', 'expense'])->orderBy('code')->get(),
        ]);
    }
}
