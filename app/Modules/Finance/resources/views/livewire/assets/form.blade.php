<div>
    <x-page-header :title="$asset ? $asset->code.' · '.$asset->name : 'New asset'" :description="__('Record only: it does not post to accounts or stock.')" />
    <div class="grid gap-6 xl:grid-cols-3">
        <form wire:submit="save" data-save-shortcut class="xl:col-span-2">
<x-form-errors />
            <x-card>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-input :label="__('Code')" wire:model="code" :placeholder="__('Automatic')" />
                    <x-input :label="__('Name')" wire:model="name" required class="lg:col-span-2" />
                    <x-input :label="__('Category')" wire:model="category" :placeholder="__('Vehicle, AC, computer, land…')" />
                    <x-date-input :label="__('Purchase date')" wire:model="purchase_date" />
                    <x-input :label="'Value ('.base_currency().')'" type="number" step="any" min="0" wire:model="value" />
                    <x-input :label="__('Location')" wire:model="location" />
                    <x-select :label="__('Assigned to')" wire:model="assigned_employee_id" :options="$employees" placeholder="—" />
                    <x-input :label="__('Serial number')" wire:model="serial_number" />
                    <x-select :label="__('Status')" wire:model="status" :options="\App\Modules\Finance\Models\Asset::STATUSES" />
                    <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
                    <x-input :label="__('Useful life (months)')" type="number" min="1" wire:model="useful_life_months" :help="__('Leave empty for assets that are not depreciated (e.g. land).')" />
                    <x-input :label="'Salvage value ('.base_currency().')'" wire:model="salvage_value" inputmode="decimal" :help="__('Expected value at the end of its life.')" />
                    <x-date-input :label="__('Depreciation starts')" wire:model="depreciation_start" :help="__('Usually the month it was put to use.')" />
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    @if ($asset) @can('assets.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Remove this asset from the register?') }}">{{ __('Remove') }}</x-button> @endcan @endif
                    <x-button variant="ghost" :href="route('finance.assets.index')">{{ __('Back') }}</x-button>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </div>
            </x-card>
        </form>
        @if ($asset)
            <div class="space-y-6">
                @if ($asset->useful_life_months)
                    <x-card :title="__('Depreciation')" :description="'Straight line: '.\App\Support\Format::money($monthly ?? '0').' a month.'" :padding="false">
                        <div class="grid grid-cols-3 gap-4 px-4 py-3 text-sm sm:px-6">
                            <div><div class="text-xs text-subtle">{{ __('Cost') }}</div><div class="tabular text-fg">@money($asset->value)</div></div>
                            <div><div class="text-xs text-subtle">{{ __('Accumulated') }}</div><div class="tabular text-fg">@money($accumulated)</div></div>
                            <div><div class="text-xs text-subtle">{{ __('Book value') }}</div><div class="tabular font-semibold text-fg">@money($bookValue)</div></div>
                        </div>
                        <x-table :empty="__('Not depreciated yet. Run depreciation from the asset register.')">
                            <x-slot:head><x-table.th>{{ __('Month') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th>{{ __('Journal') }}</x-table.th></x-slot:head>
                            @foreach ($history as $d)
                                <tr wire:key="dep-{{ $d->id }}"><x-table.td>{{ $d->period->format('F Y') }}</x-table.td><x-table.td align="right">@money($d->amount)</x-table.td>
                                    <x-table.td><a href="{{ route('finance.journals.show', $d->journal_id) }}" wire:navigate class="font-mono text-xs text-link hover:underline">{{ $d->journal->number }}</a></x-table.td></tr>
                            @endforeach
                        </x-table>
                    </x-card>
                @endif
                <x-card :title="__('Attachments')"><livewire:core::shared.attachments :model="$asset" :key="'a-'.$asset->id" /></x-card>
                <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$asset" :key="'n-'.$asset->id" /></x-card>
                <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$asset" :key="'h-'.$asset->id" /></x-card>
            </div>
        @endif
    </div>
</div>
