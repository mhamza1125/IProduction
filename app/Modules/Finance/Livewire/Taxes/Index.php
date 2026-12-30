<?php

namespace App\Modules\Finance\Livewire\Taxes;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Models\TaxRule;
use App\Modules\Finance\Services\TaxSetup;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Tax codes, tax groups and the rules that pick a default group (P7).
 */
#[Title('Taxes')]
class Index extends Component
{
    // Code form
    public bool $showCode = false;

    #[Locked]
    public ?int $codeId = null;

    /** @var array{code: string, name: string, type: string, rate: string, is_compound: bool, gl_account_id: int|string|null, effective_from: string|null, effective_to: string|null, is_active: bool} */
    public array $code = ['code' => '', 'name' => '', 'type' => 'output', 'rate' => '', 'is_compound' => false, 'gl_account_id' => null, 'effective_from' => null, 'effective_to' => null, 'is_active' => true];

    // Group form
    public bool $showGroup = false;

    #[Locked]
    public ?int $groupId = null;

    public string $group_code = '';

    public string $group_name = '';

    public bool $group_active = true;

    /** @var list<int|string> tax code ids in order */
    public array $group_codes = [];

    // Rule form
    public bool $showRule = false;

    /** @var array{direction: string, party_status: string, item_category: string, tax_group_id: int|string|null} */
    public array $rule = ['direction' => 'sales', 'party_status' => '', 'item_category' => '', 'tax_group_id' => null];

    public string $rounding = 'line';

    public function mount(Settings $settings): void
    {
        $this->rounding = $settings->get('tax.rounding') === 'document' ? 'document' : 'line';
    }

    public function createCode(): void
    {
        $this->resetValidation();
        $this->reset('codeId', 'code');
        $this->showCode = true;
    }

    public function editCode(int $id): void
    {
        $c = TaxCode::query()->findOrFail($id);
        $this->resetValidation();
        $this->codeId = $c->id;
        $this->code = ['code' => $c->code, 'name' => $c->name, 'type' => $c->type, 'rate' => rtrim(rtrim((string) $c->rate, '0'), '.'), 'is_compound' => $c->is_compound,
            'gl_account_id' => $c->gl_account_id, 'effective_from' => $c->effective_from?->format('Y-m-d'), 'effective_to' => $c->effective_to?->format('Y-m-d'), 'is_active' => $c->is_active];
        $this->showCode = true;
    }

    public function saveCode(): void
    {
        $this->authorize($this->codeId ? 'tax_codes.edit' : 'tax_codes.create');
        $data = $this->validate([
            'code.code' => ['required', 'string', 'max:30', Rule::unique('tax_codes', 'code')->ignore($this->codeId)],
            'code.name' => ['required', 'string', 'max:100'],
            'code.type' => ['required', Rule::in(array_keys(TaxCode::TYPES))],
            'code.rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'code.is_compound' => ['boolean'],
            'code.gl_account_id' => ['nullable', Rule::exists('gl_accounts', 'id')->where('is_active', true)->whereIn('type', ['asset', 'liability', 'expense'])],
            'code.effective_from' => ['nullable', 'date_format:Y-m-d'],
            'code.effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:code.effective_from'],
            'code.is_active' => ['boolean'],
        ], [], ['code.code' => 'code', 'code.name' => 'name', 'code.rate' => 'rate', 'code.effective_to' => 'end date', 'code.effective_from' => 'start date'])['code'];
        $model = $this->codeId ? TaxCode::query()->findOrFail($this->codeId) : new TaxCode;
        // A used code keeps its rate and type: posted tax lines refer to it. End it and add a new one instead.
        if ($model->exists && $model->isUsed() && ((string) $model->rate !== number_format((float) $data['rate'], 4, '.', '') || $model->type !== $data['type'])) {
            $this->addError('code.rate', __('This code is used on documents: give it an end date and add a new code for the new rate.'));

            return;
        }
        $model->fill(['code' => $data['code'], 'name' => $data['name'], 'type' => $data['type'], 'rate' => (string) $data['rate'], 'is_compound' => $data['is_compound'],
            'gl_account_id' => $data['gl_account_id'] ?: null, 'effective_from' => $data['effective_from'] ?: null, 'effective_to' => $data['effective_to'] ?: null, 'is_active' => $data['is_active']])->save();
        $this->showCode = false;
        $this->dispatch('toast', message: __('Tax code saved.'));
    }

    public function deleteCode(int $id): void
    {
        $this->authorize('tax_codes.delete');
        $c = TaxCode::query()->findOrFail($id);
        if ($c->isUsed() || DB::table('tax_group_codes')->where('tax_code_id', $c->id)->exists() || DB::table('payments')->where('withholding_tax_code_id', $c->id)->exists() || DB::table('receipt_deductions')->where('tax_code_id', $c->id)->exists()) {
            $this->dispatch('toast', type: 'error', message: __('This code is in use: deactivate it or give it an end date instead.'));

            return;
        }
        $c->delete();
        $this->dispatch('toast', message: __('Tax code deleted.'));
    }

    public function createGroup(): void
    {
        $this->resetValidation();
        $this->reset('groupId', 'group_code', 'group_name', 'group_active', 'group_codes');
        $this->showGroup = true;
    }

    public function editGroup(int $id): void
    {
        $g = TaxGroup::query()->with('codes')->findOrFail($id);
        $this->resetValidation();
        $this->groupId = $g->id;
        $this->group_code = $g->code;
        $this->group_name = $g->name;
        $this->group_active = $g->is_active;
        $this->group_codes = $g->codes->pluck('id')->all();
        $this->showGroup = true;
    }

    public function saveGroup(): void
    {
        $this->authorize($this->groupId ? 'tax_codes.edit' : 'tax_codes.create');
        $this->validate([
            'group_code' => ['required', 'string', 'max:30', Rule::unique('tax_groups', 'code')->ignore($this->groupId)],
            'group_name' => ['required', 'string', 'max:100'],
            'group_active' => ['boolean'],
            'group_codes' => ['array'],
            'group_codes.*' => ['integer', Rule::exists('tax_codes', 'id')->whereNotIn('type', TaxCode::WITHHOLDING)],
        ], [], ['group_code' => 'code', 'group_name' => 'name', 'group_codes.*' => 'tax code']);
        DB::transaction(function () {
            $g = $this->groupId ? TaxGroup::query()->findOrFail($this->groupId) : new TaxGroup;
            $g->fill(['code' => $this->group_code, 'name' => $this->group_name, 'is_active' => $this->group_active])->save();
            $sync = [];
            foreach (array_values(array_unique(array_map('intval', $this->group_codes))) as $i => $id) {
                $sync[$id] = ['sort_order' => $i];
            }
            $g->codes()->sync($sync);
            activity('settings')->performedOn($g)->event('updated')->withProperties(['attributes' => ['codes' => array_keys($sync)]])->log('Changed tax group codes');
        });
        $this->showGroup = false;
        $this->dispatch('toast', message: __('Tax group saved.'));
    }

    public function createRule(): void
    {
        $this->resetValidation();
        $this->reset('rule');
        $this->showRule = true;
    }

    public function saveRule(): void
    {
        $this->authorize('tax_codes.edit');
        $data = $this->validate([
            'rule.direction' => ['required', Rule::in(['sales', 'purchases'])],
            'rule.party_status' => ['nullable', Rule::in(array_keys(TaxRule::PARTY_STATUSES))],
            'rule.item_category' => ['nullable', Rule::in(array_keys(TaxRule::ITEM_CATEGORIES))],
            'rule.tax_group_id' => ['nullable', Rule::exists('tax_groups', 'id')],
        ])['rule'];
        TaxRule::query()->updateOrCreate(
            ['direction' => $data['direction'], 'party_status' => $data['party_status'] ?: null, 'item_category' => $data['item_category'] ?: null],
            ['tax_group_id' => $data['tax_group_id'] ?: null],
        );
        $this->showRule = false;
        $this->dispatch('toast', message: __('Tax rule saved.'));
    }

    public function deleteRule(int $id): void
    {
        $this->authorize('tax_codes.edit');
        TaxRule::query()->findOrFail($id)->delete();
        $this->dispatch('toast', message: __('Tax rule removed.'));
    }

    public function saveRounding(Settings $settings): void
    {
        $this->authorize('tax_codes.edit');
        $this->validate(['rounding' => ['required', Rule::in(['line', 'document'])]]);
        $settings->set('tax.rounding', $this->rounding);
        activity('settings')->event('updated')->withProperties(['attributes' => ['tax.rounding' => $this->rounding]])->log('Changed tax rounding');
        $this->dispatch('toast', message: __('Saved.'));
    }

    public function loadDefaults(TaxSetup $setup): void
    {
        $this->authorize('tax_codes.create');
        try {
            $added = $setup->loadPackDefaults();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('Added :codes codes, :groups groups and :rules rules.', $added));
    }

    public function render(): View
    {
        return view('finance::livewire.taxes.index', [
            'codes' => TaxCode::query()->with('glAccount')->orderBy('type')->orderBy('code')->get(),
            'groups' => TaxGroup::query()->with('codes')->orderBy('code')->get(),
            'rules' => TaxRule::query()->with('group')->orderBy('direction')->orderBy('party_status')->orderBy('item_category')->get(),
            'accounts' => GlAccount::query()->postable()->whereIn('type', ['asset', 'liability', 'expense'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
            'lineCodes' => TaxCode::query()->whereNotIn('type', TaxCode::WITHHOLDING)->orderBy('code')->get(),
            'groupOptions' => TaxGroup::query()->orderBy('name')->pluck('name', 'id'),
            'packTaxes' => regional()->pack()->taxCodes() !== [],
        ]);
    }
}
