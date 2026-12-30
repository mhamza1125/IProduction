<div>
    <x-page-header :title="__('Taxes')" :description="__('Tax codes (rates and accounts), the groups a document line can carry, and the rules that pick the default group from the party\'s tax status and the item\'s tax category.')">
        @can('tax_codes.create')
            @if ($packTaxes)<x-button variant="secondary" wire:click="loadDefaults" wire:confirm="{{ __('Add the country pack\'s default tax codes, groups and rules? Existing ones are kept.') }}">{{ __('Load country pack defaults') }}</x-button>@endif
            <x-button wire:click="createCode" icon="plus">{{ __('New tax code') }}</x-button>
        @endcan
    </x-page-header>
    @include('finance::partials.setup-tabs')

    <div class="space-y-6">
        <x-card :title="__('Tax codes')" :padding="false">
            <x-table :empty="__('No tax codes yet.')">
                <x-slot:head>
                    <x-table.th>{{ __('Code') }}</x-table.th><x-table.th>{{ __('Name') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th>
                    <x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th>{{ __('Account') }}</x-table.th><x-table.th>{{ __('Applies') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
                    <x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th>
                </x-slot:head>
                @foreach ($codes as $c)
                    <tr wire:key="tc-{{ $c->id }}">
                        <x-table.td class="font-mono">{{ $c->code }}</x-table.td>
                        <x-table.td>{{ $c->name }}@if ($c->is_compound) <span class="text-xs text-subtle">({{ __('compound') }})</span>@endif</x-table.td>
                        <x-table.td class="text-muted">{{ __(\App\Modules\Finance\Models\TaxCode::TYPES[$c->type] ?? $c->type) }}</x-table.td>
                        <x-table.td align="right">{{ \App\Support\Decimal::round($c->rate, 2) }}%</x-table.td>
                        <x-table.td class="text-muted">{{ $c->account()->code }} {{ $c->account()->name }}</x-table.td>
                        <x-table.td class="text-xs text-subtle">@if ($c->effective_from) @date($c->effective_from) @endif – @if ($c->effective_to) @date($c->effective_to) @endif</x-table.td>
                        <x-table.td><x-status :status="$c->is_active ? 'active' : 'inactive'" /></x-table.td>
                        <x-table.td align="right" class="whitespace-nowrap">
                            @can('tax_codes.edit')<x-button variant="ghost" size="sm" wire:click="editCode({{ $c->id }})">{{ __('Edit') }}</x-button>@endcan
                            @can('tax_codes.delete')<x-button variant="ghost" size="sm" wire:click="deleteCode({{ $c->id }})" wire:confirm="{{ __('Delete this tax code?') }}">{{ __('Delete') }}</x-button>@endcan
                        </x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <div class="grid gap-6 xl:grid-cols-2">
            <x-card :title="__('Tax groups')" :padding="false">
                <x-slot:actions>@can('tax_codes.create')<x-button size="sm" variant="secondary" icon="plus" wire:click="createGroup">{{ __('Add') }}</x-button>@endcan</x-slot:actions>
                <x-table :empty="__('No tax groups yet.')">
                    <x-slot:head><x-table.th>{{ __('Group') }}</x-table.th><x-table.th>{{ __('Taxes, in order') }}</x-table.th><x-table.th align="right"><span class="sr-only">{{ __('Actions') }}</span></x-table.th></x-slot:head>
                    @foreach ($groups as $g)
                        <tr wire:key="tg-{{ $g->id }}">
                            <x-table.td><span class="font-mono">{{ $g->code }}</span> {{ $g->name }}@unless ($g->is_active) <x-status status="inactive" />@endunless</x-table.td>
                            <x-table.td class="text-muted">{{ $g->codes->map(fn ($c) => $c->code.' '.\App\Support\Decimal::round($c->rate, 2).'%')->implode(' + ') }}</x-table.td>
                            <x-table.td align="right">@can('tax_codes.edit')<x-button variant="ghost" size="sm" wire:click="editGroup({{ $g->id }})">{{ __('Edit') }}</x-button>@endcan</x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>

            <x-card :title="__('Default tax rules')" :padding="false">
                <x-slot:actions>@can('tax_codes.edit')<x-button size="sm" variant="secondary" icon="plus" wire:click="createRule">{{ __('Add') }}</x-button>@endcan</x-slot:actions>
                <x-table :empty="__('No rules: lines start without tax.')">
                    <x-slot:head><x-table.th>{{ __('For') }}</x-table.th><x-table.th>{{ __('Party status') }}</x-table.th><x-table.th>{{ __('Item category') }}</x-table.th><x-table.th>{{ __('Default group') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                    @foreach ($rules as $r)
                        <tr wire:key="tr-{{ $r->id }}">
                            <x-table.td>{{ __(ucfirst($r->direction)) }}</x-table.td>
                            <x-table.td>{{ $r->party_status ? __(\App\Modules\Finance\Models\TaxRule::PARTY_STATUSES[$r->party_status]) : __('Any') }}</x-table.td>
                            <x-table.td>{{ $r->item_category ? __(\App\Modules\Finance\Models\TaxRule::ITEM_CATEGORIES[$r->item_category]) : __('Any') }}</x-table.td>
                            <x-table.td>{{ $r->group?->name ?? __('No tax') }}</x-table.td>
                            <x-table.td align="right">@can('tax_codes.edit')<x-button variant="ghost" size="sm" wire:click="deleteRule({{ $r->id }})" wire:confirm="{{ __('Remove this rule?') }}">{{ __('Remove') }}</x-button>@endcan</x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>

        <x-card :title="__('Rounding')">
            <form wire:submit="saveRounding" class="flex flex-wrap items-end gap-3">
<x-form-errors :for="['rounding']" />
                <x-select :label="__('Round tax')" wire:model="rounding" :options="['line' => __('Per line'), 'document' => __('Per document (total per tax code)')]" />
                @can('tax_codes.edit')<x-button type="submit" variant="secondary">{{ __('Save') }}</x-button>@endcan
            </form>
        </x-card>
    </div>

    <x-modal wire:model="showCode" :title="$codeId ? __('Edit tax code') : __('New tax code')">
        <form wire:submit="saveCode" id="code-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['code.code', 'code.name', 'code.type', 'code.rate', 'code.gl_account_id', 'code.effective_from', 'code.effective_to']" />
            <x-input :label="__('Code')" wire:model="code.code" required />
            <x-input :label="__('Rate (%)')" type="number" step="any" min="0" max="100" wire:model="code.rate" required />
            <x-input :label="__('Name')" wire:model="code.name" required class="sm:col-span-2" />
            <x-select :label="__('Type')" wire:model="code.type" :options="\App\Modules\Finance\Models\TaxCode::TYPES" class="sm:col-span-2" />
            <x-select :label="__('Account')" wire:model="code.gl_account_id" :options="$accounts" :placeholder="__('Default for the type')" class="sm:col-span-2" />
            <x-date-input :label="__('Applies from')" wire:model="code.effective_from" />
            <x-date-input :label="__('Applies until')" wire:model="code.effective_to" />
            <x-checkbox wire:model="code.is_compound" :label="__('Compound')" :help="__('Charged on the amount plus the taxes before it in the group.')" />
            <x-checkbox wire:model="code.is_active" :label="__('Active')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="code-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal wire:model="showGroup" :title="$groupId ? __('Edit tax group') : __('New tax group')">
        <form wire:submit="saveGroup" id="group-form" class="space-y-4">
<x-form-errors :for="['group_code', 'group_name', 'group_codes']" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Code')" wire:model="group_code" required />
                <x-input :label="__('Name')" wire:model="group_name" required />
            </div>
            <fieldset>
                <legend class="text-sm font-medium text-muted">{{ __('Taxes (applied in the order ticked)') }}</legend>
                <div class="mt-2 space-y-2">
                    @foreach ($lineCodes as $c)
                        <x-checkbox wire:model="group_codes" value="{{ $c->id }}" :label="$c->code.' · '.$c->name.' ('.\App\Support\Decimal::round($c->rate, 2).'%)'" />
                    @endforeach
                </div>
            </fieldset>
            <x-checkbox wire:model="group_active" :label="__('Active')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="group-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>

    <x-modal wire:model="showRule" :title="__('Default tax rule')">
        <form wire:submit="saveRule" id="rule-form" class="grid gap-4 sm:grid-cols-2">
<x-form-errors :for="['rule.direction', 'rule.party_status', 'rule.item_category', 'rule.tax_group_id']" />
            <x-select :label="__('For')" wire:model="rule.direction" :options="['sales' => __('Sales'), 'purchases' => __('Purchases')]" />
            <x-select :label="__('Default group')" wire:model="rule.tax_group_id" :options="$groupOptions" :placeholder="__('No tax')" />
            <x-select :label="__('Party tax status')" wire:model="rule.party_status" :options="\App\Modules\Finance\Models\TaxRule::PARTY_STATUSES" :placeholder="__('Any')" />
            <x-select :label="__('Item tax category')" wire:model="rule.item_category" :options="\App\Modules\Finance\Models\TaxRule::ITEM_CATEGORIES" :placeholder="__('Any')" />
        </form>
        <x-slot:footer>
            <x-button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-button>
            <x-button type="submit" form="rule-form">{{ __('Save') }}</x-button>
        </x-slot:footer>
    </x-modal>
</div>
