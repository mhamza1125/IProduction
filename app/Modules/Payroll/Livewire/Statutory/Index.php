<?php

namespace App\Modules\Payroll\Livewire\Statutory;

use App\Modules\Core\Services\Settings;
use App\Modules\Payroll\Models\ContributionScheme;
use App\Modules\Payroll\Models\PayrollTaxTable;
use App\Modules\Payroll\Services\ProvidentFund;
use App\Modules\Payroll\Services\Settlements;
use App\Modules\Payroll\Services\Statutory;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Payroll › Statutory (P24): switch income tax and contributions on, the tax
 * slabs per tax year, contribution schemes and their members, tax exemptions.
 */
#[Title('Payroll taxes and contributions')]
class Index extends Component
{
    public bool $income_tax = false;

    public bool $contributions = false;

    public int $tax_year_start_month = 7;

    /** Retirement benefits (P26): gratuity paid in the final settlement. */
    public bool $gratuity_enabled = false;

    public string $gratuity_days_per_year = '30';

    public string $gratuity_min_years = '1';

    public bool $gratuity_pro_rata = false;

    /** Accrue gratuity every month with payroll (IAS 19) instead of expensing it at exit. */
    public bool $gratuity_accrual = false;

    /** Provident fund (X1). */
    public bool $pf_enabled = false;

    public string $pf_employee_rate = '8.33';

    public string $pf_employer_rate = '8.33';

    public string $pf_basis = 'basic';

    public string $pf_vesting = '0:100';

    public string $pf_loan_max_percent = '80';

    public ?string $pf_joined_on = null;

    /** table | scheme | members | null */
    public ?string $form = null;

    #[Locked]
    public ?int $editId = null;

    /** @var array<string, mixed> */
    public array $table = ['name' => '', 'effective_from' => null, 'surcharge_threshold' => '', 'surcharge_rate' => '', 'notes' => ''];

    /** @var list<array<string, string|null>> */
    public array $slabs = [];

    /** @var array<string, mixed> */
    public array $scheme = ['code' => '', 'name' => '', 'employee_rate' => '0', 'employer_rate' => '0', 'base_type' => 'fixed', 'base_amount' => '', 'max_wage' => '', 'is_active' => true];

    /** @var array<int, array{on?: bool, reg?: string|null}> employee id => membership, as sent by the browser */
    public array $members = [];

    public ?int $exempt_employee_id = null;

    public string $exempt_reason = '';

    public function mount(Statutory $statutory, Settings $settings): void
    {
        $this->income_tax = $statutory->incomeTaxOn();
        $this->contributions = $statutory->contributionsOn();
        $this->tax_year_start_month = $statutory->taxYearStartMonth();
        $s = app(Settlements::class);
        $this->gratuity_enabled = (bool) $s->setting('payroll.gratuity_enabled');
        $this->gratuity_days_per_year = (string) $s->setting('payroll.gratuity_days_per_year');
        $this->gratuity_min_years = (string) $s->setting('payroll.gratuity_min_years');
        $this->gratuity_pro_rata = (bool) $s->setting('payroll.gratuity_pro_rata');
        $this->gratuity_accrual = (bool) $s->setting('payroll.gratuity_accrual');
        $pf = app(ProvidentFund::class);
        $this->pf_enabled = $pf->enabled();
        foreach (['pf_employee_rate', 'pf_employer_rate', 'pf_basis', 'pf_vesting', 'pf_loan_max_percent'] as $k) {
            $this->{$k} = (string) $pf->setting('payroll.'.$k);
        }
    }

    public function savePf(Settings $settings, ProvidentFund $pf): void
    {
        $this->authorize('payroll_statutory.edit');
        $data = $this->validate([
            'pf_enabled' => ['boolean'], 'pf_employee_rate' => ['required', 'numeric', 'min:0', 'max:100'], 'pf_employer_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pf_basis' => ['required', Rule::in(array_keys(ProvidentFund::BASES))], 'pf_vesting' => ['required', 'string', 'max:200'],
            'pf_loan_max_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        try {
            $pf->vesting($data['pf_vesting']);
        } catch (DocumentException $e) {
            $this->addError('pf_vesting', $e->getMessage());

            return;
        }
        $values = [];
        foreach ($data as $k => $v) {
            $values['payroll.'.$k] = is_bool($v) ? $v : (string) $v;
        }
        $settings->setMany($values);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed provident fund settings');
        $this->dispatch('toast', message: __('Provident fund settings saved.'));
    }

    public function editPfMembers(): void
    {
        $current = DB::table('pf_members')->whereNull('left_on')->pluck('member_no', 'employee_id');
        $this->members = [];
        foreach (Employee::query()->where('is_active', true)->orderBy('name')->pluck('id') as $id) {
            $this->members[(int) $id] = ['on' => $current->has($id), 'reg' => (string) $current->get($id, '')];
        }
        $this->pf_joined_on = now()->startOfMonth()->format('Y-m-d');
        $this->form = 'pf_members';
    }

    public function savePfMembers(ProvidentFund $pf): void
    {
        $this->authorize('payroll_statutory.edit');
        $this->validate(['members' => ['array'], 'members.*.on' => ['boolean'], 'members.*.reg' => ['nullable', 'string', 'max:50'], 'pf_joined_on' => ['required', 'date_format:Y-m-d']]);
        $pf->setMembers(collect($this->members)->filter(fn ($m) => (bool) ($m['on'] ?? false))->map(fn ($m) => (string) ($m['reg'] ?? ''))->all(), Carbon::parse($this->pf_joined_on));
        $this->form = null;
        $this->dispatch('toast', message: __('Members saved.'));
    }

    public function saveBenefits(Settings $settings): void
    {
        $this->authorize('payroll_statutory.edit');
        $data = $this->validate(['gratuity_enabled' => ['boolean'], 'gratuity_days_per_year' => ['required', 'numeric', 'min:0', 'max:365'],
            'gratuity_min_years' => ['required', 'numeric', 'min:0', 'max:50'], 'gratuity_pro_rata' => ['boolean'], 'gratuity_accrual' => ['boolean']]);
        $values = ['payroll.gratuity_enabled' => $data['gratuity_enabled'], 'payroll.gratuity_days_per_year' => (string) $data['gratuity_days_per_year'],
            'payroll.gratuity_min_years' => (string) $data['gratuity_min_years'], 'payroll.gratuity_pro_rata' => $data['gratuity_pro_rata'],
            'payroll.gratuity_accrual' => $data['gratuity_accrual']];
        $settings->setMany($values);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed retirement benefit settings');
        $this->dispatch('toast', message: __('Saved.'));
    }

    public function saveSwitches(Settings $settings): void
    {
        $this->authorize('payroll_statutory.edit');
        $data = $this->validate(['income_tax' => ['boolean'], 'contributions' => ['boolean'], 'tax_year_start_month' => ['required', 'integer', 'between:1,12']]);
        $settings->setMany(['payroll.income_tax' => $data['income_tax'], 'payroll.contributions' => $data['contributions'], 'payroll.tax_year_start_month' => (int) $data['tax_year_start_month']]);
        activity('settings')->event('updated')->withProperties(['attributes' => $data])->log('Changed payroll tax and contribution settings');
        $this->dispatch('toast', message: __('Saved. Recalculate draft payrolls to apply.'));
    }

    public function loadDefaults(Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        $done = $statutory->loadCountryDefaults();
        $this->tax_year_start_month = $statutory->taxYearStartMonth();
        $this->dispatch('toast', message: __(':t tax table(s) and :s scheme(s) added from the country pack. Check them with your tax adviser.', ['t' => $done['tables'], 's' => $done['schemes']]));
    }

    public function newTable(): void
    {
        $this->resetValidation();
        $this->editId = null;
        $this->table = ['name' => '', 'effective_from' => null, 'surcharge_threshold' => '', 'surcharge_rate' => '', 'notes' => ''];
        $this->slabs = [['from' => '0', 'to' => '', 'fixed' => '0', 'rate' => '0']];
        $this->form = 'table';
    }

    public function editTable(int $id): void
    {
        $t = PayrollTaxTable::query()->findOrFail($id);
        $this->resetValidation();
        $this->editId = $t->id;
        $this->table = ['name' => $t->name, 'effective_from' => $t->effective_from->format('Y-m-d'), 'surcharge_threshold' => (string) $t->surcharge_threshold,
            'surcharge_rate' => (string) $t->surcharge_rate, 'notes' => (string) $t->notes];
        $this->slabs = array_map(fn ($s) => array_map(fn ($v) => $v === null ? '' : (string) $v, $s), $t->slabs);
        $this->form = 'table';
    }

    public function addSlab(): void
    {
        $last = end($this->slabs) ?: ['to' => '0'];
        $this->slabs[] = ['from' => (string) ($last['to'] ?? ''), 'to' => '', 'fixed' => '0', 'rate' => '0'];
    }

    public function removeSlab(int $i): void
    {
        unset($this->slabs[$i]);
        $this->slabs = array_values($this->slabs);
    }

    public function saveTable(Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        $this->validate([
            'table.name' => ['required', 'string', 'max:150'],
            'table.effective_from' => ['required', 'date_format:Y-m-d', Rule::unique('payroll_tax_tables', 'effective_from')->ignore($this->editId)],
            'table.surcharge_threshold' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'table.surcharge_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'table.notes' => ['nullable', 'string', 'max:500'],
            'slabs' => ['required', 'array', 'min:1', 'max:20'],
            'slabs.*.from' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'slabs.*.to' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'slabs.*.fixed' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'slabs.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['table.effective_from' => 'tax year start']);
        try {
            $statutory->saveTable($this->editId ? PayrollTaxTable::query()->findOrFail($this->editId) : null, $this->table, $this->slabs);
        } catch (DocumentException $e) {
            $this->addError('slabs', $e->getMessage());

            return;
        }
        $this->form = null;
        $this->dispatch('toast', message: __('Tax table saved.'));
    }

    public function deleteTable(int $id, Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        try {
            $statutory->deleteTable(PayrollTaxTable::query()->findOrFail($id));
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('Tax table deleted.'));
    }

    public function newScheme(): void
    {
        $this->resetValidation();
        $this->editId = null;
        $this->scheme = ['code' => '', 'name' => '', 'employee_rate' => '0', 'employer_rate' => '0', 'base_type' => 'fixed', 'base_amount' => '', 'max_wage' => '', 'is_active' => true];
        $this->form = 'scheme';
    }

    public function editScheme(int $id): void
    {
        $s = ContributionScheme::query()->findOrFail($id);
        $this->resetValidation();
        $this->editId = $s->id;
        $this->scheme = ['code' => $s->code, 'name' => $s->name, 'employee_rate' => (string) $s->employee_rate, 'employer_rate' => (string) $s->employer_rate,
            'base_type' => $s->base_type, 'base_amount' => (string) $s->base_amount, 'max_wage' => (string) $s->max_wage, 'is_active' => $s->is_active];
        $this->form = 'scheme';
    }

    public function saveScheme(): void
    {
        $this->authorize('payroll_statutory.edit');
        $data = $this->validate([
            'scheme.code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('contribution_schemes', 'code')->ignore($this->editId)],
            'scheme.name' => ['required', 'string', 'max:150'],
            'scheme.employee_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'scheme.employer_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'scheme.base_type' => ['required', Rule::in(array_keys(ContributionScheme::BASE_TYPES))],
            'scheme.base_amount' => [Rule::requiredIf($this->scheme['base_type'] === 'fixed'), 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'scheme.max_wage' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'scheme.is_active' => ['boolean'],
        ])['scheme'];
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);
        ($this->editId ? ContributionScheme::query()->findOrFail($this->editId) : new ContributionScheme)->fill($data)->save();
        $this->form = null;
        $this->dispatch('toast', message: __('Scheme saved.'));
    }

    public function editMembers(int $id): void
    {
        $scheme = ContributionScheme::query()->findOrFail($id);
        $current = DB::table('employee_contribution_schemes')->where('contribution_scheme_id', $scheme->id)->pluck('registration_no', 'employee_id');
        $this->members = [];
        foreach (Employee::query()->where('is_active', true)->orderBy('name')->pluck('id') as $id2) {
            $this->members[(int) $id2] = ['on' => $current->has($id2), 'reg' => (string) $current->get($id2, '')];
        }
        $this->editId = $scheme->id;
        $this->form = 'members';
    }

    public function saveMembers(Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        $this->validate(['members' => ['array'], 'members.*.on' => ['boolean'], 'members.*.reg' => ['nullable', 'string', 'max:50']]);
        $scheme = ContributionScheme::query()->findOrFail($this->editId);
        $statutory->setMembers($scheme, collect($this->members)->filter(fn ($m) => (bool) ($m['on'] ?? false))->map(fn ($m) => (string) ($m['reg'] ?? ''))->all());
        $this->form = null;
        $this->dispatch('toast', message: __('Members saved.'));
    }

    public function addExemption(Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        $this->validate(['exempt_employee_id' => ['required', Rule::exists('employees', 'id')], 'exempt_reason' => ['required', 'string', 'max:255']]);
        $statutory->setExemption(Employee::query()->findOrFail($this->exempt_employee_id), $this->exempt_reason);
        $this->reset('exempt_employee_id', 'exempt_reason');
        $this->dispatch('toast', message: __('Exemption saved.'));
    }

    public function removeExemption(int $employeeId, Statutory $statutory): void
    {
        $this->authorize('payroll_statutory.edit');
        $statutory->setExemption(Employee::query()->findOrFail($employeeId), null);
    }

    public function cancel(): void
    {
        $this->form = null;
    }

    public function render(): View
    {
        return view('payroll::livewire.statutory.index', [
            'tables' => PayrollTaxTable::query()->orderByDesc('effective_from')->get(),
            'schemes' => ContributionScheme::query()->withCount('employees')->orderBy('code')->get(),
            'pfMembers' => DB::table('pf_members')->whereNull('left_on')->count(),
            'exemptions' => DB::table('employee_tax_exemptions as x')->join('employees as e', 'e.id', '=', 'x.employee_id')->orderBy('e.name')->get(['e.id', 'e.name', 'e.code', 'x.reason']),
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => now()->startOfYear()->month($m)->format('F')])->all(),
        ]);
    }
}
