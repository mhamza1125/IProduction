<div>
    <x-page-header :title="__('Payroll taxes and contributions')" :description="__('Income tax withheld from pay and contributions such as EOBI and social security. Rates come from the country pack as starting values: check them with your tax adviser every year.')">
        @can('payroll_statutory.edit')
            <x-button variant="secondary" wire:click="loadDefaults">{{ __('Load country defaults') }}</x-button>
        @endcan
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Tax tables --}}
            <x-card :padding="false" :title="__('Income tax slabs')" :description="__('One table per tax year. The table starting on or before the payroll month applies. Tax = fixed amount + rate % of the income above the slab start.')">
                <x-table :empty="__('No tax tables. Load the country defaults or add one.')">
                    <x-slot:head><x-table.th>{{ __('Tax year from') }}</x-table.th><x-table.th>{{ __('Name') }}</x-table.th><x-table.th align="right">{{ __('Slabs') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                    @foreach ($tables as $t)
                        <tr wire:key="tt-{{ $t->id }}">
                            <x-table.td>@date($t->effective_from)</x-table.td>
                            <x-table.td>{{ $t->name }}@if ($t->notes)<div class="text-xs text-subtle">{{ $t->notes }}</div>@endif</x-table.td>
                            <x-table.td align="right">{{ count($t->slabs) }}</x-table.td>
                            <x-table.td align="right">
                                @can('payroll_statutory.edit')
                                    <x-button size="sm" variant="ghost" wire:click="editTable({{ $t->id }})">{{ __('Edit') }}</x-button>
                                    <x-button size="sm" variant="ghost" wire:click="deleteTable({{ $t->id }})" wire:confirm="{{ __('Delete this tax table?') }}">{{ __('Delete') }}</x-button>
                                @endcan
                            </x-table.td>
                        </tr>
                    @endforeach
                </x-table>
                @can('payroll_statutory.edit')
<div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="newTable">{{ __('Add tax table') }}</x-button></div>
@endcan
            </x-card>

            @if ($form === 'table')
                <form wire:submit="saveTable">
<x-form-errors />
                    <x-card :title="__('Tax table')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input :label="__('Name')" wire:model="table.name" required :placeholder="__('e.g. Salary income tax 2026-27')" />
                            <x-date-input :label="__('Tax year starts')" wire:model="table.effective_from" required />
                            <x-input :label="__('Surcharge above annual income')" type="number" step="0.01" min="0" wire:model="table.surcharge_threshold" />
                            <x-input :label="__('Surcharge % of the tax')" type="number" step="0.01" min="0" max="100" wire:model="table.surcharge_rate" />
                            <x-input :label="__('Notes')" wire:model="table.notes" class="sm:col-span-2" />
                        </div>
                        <table class="mt-4 w-full text-sm">
                            <thead><tr class="text-start text-xs text-subtle"><th class="py-1 text-start">{{ __('From (annual)') }}</th><th class="text-start">{{ __('To (empty = no limit)') }}</th><th class="text-start">{{ __('Fixed tax') }}</th><th class="text-start">{{ __('Rate %') }}</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($slabs as $i => $slab)
                                    <tr wire:key="slab-{{ $i }}">
                                        @foreach (['from', 'to', 'fixed', 'rate'] as $f)
                                            <td class="py-1 pe-2"><input type="number" step="0.01" min="0" wire:model="slabs.{{ $i }}.{{ $f }}" aria-label="{{ $f }}" class="w-full rounded-md border-0 bg-surface py-1.5 text-end text-sm ring-1 ring-line-strong"></td>
                                        @endforeach
                                        <td><x-button size="sm" variant="ghost" icon="trash" wire:click="removeSlab({{ $i }})">{{ __('Remove') }}</x-button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @error('slabs') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror
                        <x-slot:footer>
                            <x-button type="button" variant="secondary" icon="plus" wire:click="addSlab" class="me-auto">{{ __('Add slab') }}</x-button>
                            <x-button type="button" variant="ghost" wire:click="cancel">{{ __('Cancel') }}</x-button>
                            <x-button type="submit">{{ __('Save table') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endif

            {{-- Schemes --}}
            <x-card :padding="false" :title="__('Contribution schemes')" :description="__('Only employees added to a scheme contribute.')">
                <x-table :empty="__('No schemes. Load the country defaults or add one.')">
                    <x-slot:head><x-table.th>{{ __('Code') }}</x-table.th><x-table.th>{{ __('Name') }}</x-table.th><x-table.th align="right">{{ __('Employee %') }}</x-table.th><x-table.th align="right">{{ __('Employer %') }}</x-table.th><x-table.th>{{ __('Base') }}</x-table.th><x-table.th align="right">{{ __('Members') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                    @foreach ($schemes as $s)
                        <tr wire:key="sc-{{ $s->id }}">
                            <x-table.td class="font-mono text-xs">{{ $s->code }}</x-table.td>
                            <x-table.td>{{ $s->name }} @if (! $s->is_active)
<x-badge>{{ __('inactive') }}</x-badge>
@endif</x-table.td>
                            <x-table.td align="right">{{ rtrim(rtrim((string) $s->employee_rate, '0'), '.') }}</x-table.td>
                            <x-table.td align="right">{{ rtrim(rtrim((string) $s->employer_rate, '0'), '.') }}</x-table.td>
                            <x-table.td>{{ $s->base_type === 'fixed' ? __('Fixed') : __('Gross pay') }}@if ($s->base_amount) · @money($s->base_amount)@endif</x-table.td>
                            <x-table.td align="right">{{ $s->employees_count }}</x-table.td>
                            <x-table.td align="right">
                                @can('payroll_statutory.edit')
                                    <x-button size="sm" variant="ghost" wire:click="editMembers({{ $s->id }})">{{ __('Members') }}</x-button>
                                    <x-button size="sm" variant="ghost" wire:click="editScheme({{ $s->id }})">{{ __('Edit') }}</x-button>
                                @endcan
                            </x-table.td>
                        </tr>
                    @endforeach
                </x-table>
                @can('payroll_statutory.edit')
<div class="border-t border-line p-3"><x-button size="sm" variant="secondary" icon="plus" wire:click="newScheme">{{ __('Add scheme') }}</x-button></div>
@endcan
            </x-card>

            @if ($form === 'scheme')
                <form wire:submit="saveScheme">
<x-form-errors />
                    <x-card :title="__('Contribution scheme')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input :label="__('Code')" wire:model="scheme.code" required />
                            <x-input :label="__('Name')" wire:model="scheme.name" required />
                            <x-input :label="__('Employee rate %')" type="number" step="0.01" min="0" max="100" wire:model="scheme.employee_rate" required />
                            <x-input :label="__('Employer rate %')" type="number" step="0.01" min="0" max="100" wire:model="scheme.employer_rate" required />
                            <x-select :label="__('Base')" wire:model="scheme.base_type" :options="\App\Modules\Payroll\Models\ContributionScheme::BASE_TYPES" />
                            <x-input :label="__('Base amount')" type="number" step="0.01" min="0" wire:model="scheme.base_amount" :help="__('Fixed: the amount the rates apply to (e.g. minimum wage). Gross: the cap.')" />
                            <x-input :label="__('Only employees earning up to')" type="number" step="0.01" min="0" wire:model="scheme.max_wage" :help="__('Empty = everyone in the scheme.')" />
                            <x-checkbox wire:model="scheme.is_active" :label="__('Active')" />
                        </div>
                        <x-slot:footer>
                            <x-button type="button" variant="ghost" wire:click="cancel">{{ __('Cancel') }}</x-button>
                            <x-button type="submit">{{ __('Save scheme') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endif

            @if ($form === 'pf_members')
                <form wire:submit="savePfMembers">
<x-form-errors />
                    <x-card :padding="false" :title="__('Provident fund members')">
                        <div class="border-b border-line px-4 py-3"><x-date-input :label="__('New members join from')" wire:model="pf_joined_on" required /></div>
                        <x-table>
                            <x-slot:head><x-table.th>{{ __('Member') }}</x-table.th><x-table.th>{{ __('Employee') }}</x-table.th><x-table.th>{{ __('Member no.') }}</x-table.th></x-slot:head>
                            @foreach ($employees as $e)
                                <tr wire:key="pfm-{{ $e->id }}">
                                    <x-table.td><input type="checkbox" wire:model="members.{{ $e->id }}.on" aria-label="{{ __('Member') }} {{ $e->name }}" class="rounded"></x-table.td>
                                    <x-table.td>{{ $e->name }} <span class="text-xs text-subtle">{{ $e->code }}</span></x-table.td>
                                    <x-table.td><input wire:model="members.{{ $e->id }}.reg" aria-label="{{ __('Member no.') }} {{ $e->name }}" class="w-40 rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></x-table.td>
                                </tr>
                            @endforeach
                        </x-table>
                        <x-slot:footer>
                            <x-button type="button" variant="ghost" wire:click="cancel">{{ __('Cancel') }}</x-button>
                            <x-button type="submit">{{ __('Save members') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endif

            @if ($form === 'members')
                <form wire:submit="saveMembers">
<x-form-errors />
                    <x-card :padding="false" :title="__('Scheme members')">
                        <x-table>
                            <x-slot:head><x-table.th>{{ __('Member') }}</x-table.th><x-table.th>{{ __('Employee') }}</x-table.th><x-table.th>{{ __('Registration no.') }}</x-table.th></x-slot:head>
                            @foreach ($employees as $e)
                                <tr wire:key="mem-{{ $e->id }}">
                                    <x-table.td><input type="checkbox" wire:model="members.{{ $e->id }}.on" aria-label="{{ __('Member') }} {{ $e->name }}" class="rounded"></x-table.td>
                                    <x-table.td>{{ $e->name }} <span class="text-xs text-subtle">{{ $e->code }}</span></x-table.td>
                                    <x-table.td><input wire:model="members.{{ $e->id }}.reg" aria-label="{{ __('Registration no.') }} {{ $e->name }}" class="w-40 rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></x-table.td>
                                </tr>
                            @endforeach
                        </x-table>
                        <x-slot:footer>
                            <x-button type="button" variant="ghost" wire:click="cancel">{{ __('Cancel') }}</x-button>
                            <x-button type="submit">{{ __('Save members') }}</x-button>
                        </x-slot:footer>
                    </x-card>
                </form>
            @endif
        </div>

        <div class="space-y-6">
            <form wire:submit="saveSwitches">
<x-form-errors :for="['income_tax', 'contributions', 'tax_year_start_month']" />
                <x-card :title="__('Switches')">
                    <div class="space-y-4">
                        <x-checkbox wire:model="income_tax" :label="__('Withhold income tax from pay')" />
                        <x-checkbox wire:model="contributions" :label="__('Deduct and post contributions')" />
                        <x-select :label="__('Tax year starts in')" wire:model="tax_year_start_month" :options="$months" />
                    </div>
                    @can('payroll_statutory.edit')
<x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
@endcan
                </x-card>
            </form>

            <form wire:submit="saveBenefits">
<x-form-errors :for="['gratuity_enabled', 'gratuity_days_per_year', 'gratuity_min_years', 'gratuity_pro_rata', 'gratuity_accrual']" />
                <x-card :title="__('Retirement benefits')" :description="__('Paid in the final settlement when an employee leaves.')">
                    <div class="space-y-4">
                        <x-checkbox wire:model="gratuity_enabled" :label="__('Pay gratuity')" />
                        <x-input :label="__('Days of last salary per year of service')" type="number" step="0.5" min="0" wire:model="gratuity_days_per_year" :help="__('Last monthly salary ÷ 30 × these days × years.')" />
                        <x-input :label="__('Minimum years of service')" type="number" step="0.5" min="0" wire:model="gratuity_min_years" />
                        <x-checkbox wire:model="gratuity_pro_rata" :label="__('Count part years (otherwise completed years only)')" />
                        <x-checkbox wire:model="gratuity_accrual" :label="__('Accrue gratuity every month with payroll (Dr Gratuity, Cr Gratuity Provision); the final settlement uses the provision first')" />
                    </div>
                    @can('payroll_statutory.edit')
                        <x-slot:footer><x-button type="submit" variant="secondary">{{ __('Save') }}</x-button></x-slot:footer>
                    @endcan
                </x-card>
            </form>

            <form wire:submit="savePf">
<x-form-errors :for="['pf_enabled', 'pf_employee_rate', 'pf_employer_rate', 'pf_basis', 'pf_vesting', 'pf_loan_max_percent']" />
                <x-card :title="__('Provident fund')" :description="__(':n members. A company can use gratuity, the provident fund or both.', ['n' => $pfMembers])">
                    <div class="space-y-4">
                        <x-checkbox wire:model="pf_enabled" :label="__('Run a provident fund')" />
                        <x-input :label="__('Employee share %')" type="number" step="0.01" min="0" max="100" wire:model="pf_employee_rate" />
                        <x-input :label="__('Employer share %')" type="number" step="0.01" min="0" max="100" wire:model="pf_employer_rate" />
                        <x-select :label="__('Of')" wire:model="pf_basis" :options="\App\Modules\Payroll\Services\ProvidentFund::BASES" />
                        <x-input :label="__('Employer share vesting')" wire:model="pf_vesting" :help="__('years:percent, e.g. 0:0, 3:50, 5:100. The rest is forfeited on leaving.')" />
                        <x-input :label="__('PF loan up to % of vested balance')" type="number" step="1" min="0" max="100" wire:model="pf_loan_max_percent" />
                    </div>
                    @can('payroll_statutory.edit')
                        <x-slot:footer>
                            <x-button type="button" variant="ghost" wire:click="editPfMembers" class="me-auto">{{ __('Members') }}</x-button>
                            <x-button type="submit" variant="secondary">{{ __('Save') }}</x-button>
                        </x-slot:footer>
                    @endcan
                </x-card>
            </form>

            <form wire:submit="addExemption">
<x-form-errors :for="['exempt_employee_id', 'exempt_reason']" />
                <x-card :title="__('Exempt from income tax')">
                    <ul class="mb-4 space-y-2 text-sm">
                        @forelse ($exemptions as $x)
                            <li class="flex items-center justify-between gap-2" wire:key="ex-{{ $x->id }}">
                                <span>{{ $x->name }} <span class="text-xs text-subtle">{{ $x->reason }}</span></span>
                                @can('payroll_statutory.edit')
<x-button size="sm" variant="ghost" wire:click="removeExemption({{ $x->id }})">{{ __('Remove') }}</x-button>
@endcan
                            </li>
                        @empty
                            <li class="text-subtle">{{ __('Nobody is exempt.') }}</li>
                        @endforelse
                    </ul>
                    @can('payroll_statutory.edit')
                        <div class="space-y-3">
                            <x-select :label="__('Employee')" wire:model="exempt_employee_id" :options="$employees->pluck('name', 'id')->all()" placeholder="—" />
                            <x-input :label="__('Reason')" wire:model="exempt_reason" />
                        </div>
                        <x-slot:footer><x-button type="submit" variant="secondary">{{ __('Add exemption') }}</x-button></x-slot:footer>
                    @endcan
                </x-card>
            </form>
        </div>
    </div>
</div>
