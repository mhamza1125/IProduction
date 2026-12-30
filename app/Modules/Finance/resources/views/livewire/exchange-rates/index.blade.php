<div>
    <x-page-header :title="__('Exchange rates')" :description="__('Base-currency value of one unit of each currency, by date. Documents use the latest rate on or before their date.')" />
    @include('finance::partials.setup-tabs')

    <div class="grid gap-6 xl:grid-cols-3">
        <x-card :title="__('FX accounting')" class="xl:col-span-3">
            @if ($enabled)
                <p class="text-sm">{{ __('On: journal lines carry base-currency amounts, gains and losses are realized on receipts and conversions, and open balances can be revalued at month end.') }}</p>
                @can('exchange_rates.edit')<x-button class="mt-3" size="sm" variant="ghost" wire:click="disableFx" wire:confirm="{{ __('Turn FX accounting off? Journals posted while it is off get no base-currency amounts.') }}">{{ __('Turn off') }}</x-button>@endcan
            @else
                <p class="text-sm text-muted">{{ __('Off: foreign-currency books are kept in their own currency and the base value is recognized when money is converted.') }}</p>
                @can('exchange_rates.edit')<x-button class="mt-3" size="sm" wire:click="enableFx" wire:confirm="{{ __('Turn FX accounting on? Earlier journals are valued at the rate on their date; rates must exist for them.') }}">{{ __('Turn on') }}</x-button>@endcan
            @endif
        </x-card>

        @can('exchange_rates.create')
            <x-card :title="__('Add a rate')">
                <form wire:submit="saveRate" class="space-y-3">
<x-form-errors :for="['new_currency', 'rate_date', 'rate']" />
                    <x-select :label="__('Currency')" wire:model="new_currency" :options="$currencies" :placeholder="__('Choose…')" required />
                    <x-date-input :label="__('Date')" wire:model="rate_date" required />
                    <x-input :label="__('Rate (:base per unit)', ['base' => base_currency()])" type="number" step="any" min="0" wire:model="rate" required />
                    <x-button type="submit">{{ __('Save rate') }}</x-button>
                </form>
            </x-card>
            <x-card :title="__('Import from CSV')">
                <form wire:submit="importFile" class="space-y-3">
<x-form-errors :for="['file']" />
                    <p class="text-xs text-subtle">{{ __('Columns: currency, date (YYYY-MM-DD), rate. An existing rate for the same date is replaced.') }}</p>
                    <input type="file" wire:model="file" accept=".csv,text/csv" aria-label="{{ __('CSV file') }}" class="text-sm">
                    @error('file')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    <x-button type="submit" variant="secondary">{{ __('Import') }}</x-button>
                    @foreach ($importErrors as $err)<p class="text-xs text-danger">{{ $err }}</p>@endforeach
                </form>
            </x-card>
        @endcan
        @can('exchange_rates.post')
            <x-card :title="__('Month-end revaluation')">
                <form wire:submit="revalue" class="space-y-3">
<x-form-errors :for="['revalue_month']" />
                    <x-input :label="__('Month')" type="month" wire:model="revalue_month" required />
                    <p class="text-xs text-subtle">{{ __('Open receivables, customer advances and bank balances in each currency are valued at the month-end rate; the entry reverses on the 1st of the next month.') }}</p>
                    <x-button type="submit" variant="secondary" :disabled="! $enabled">{{ __('Revalue') }}</x-button>
                </form>
            </x-card>
        @endcan

        <x-card :title="__('Rates')" :padding="false" class="xl:col-span-2">
            <x-slot:actions><x-select wire:model.live="currency" :options="$currencies" :placeholder="__('All currencies')" aria-label="{{ __('Currency') }}" /></x-slot:actions>
            <x-table :empty="__('No rates yet.')">
                <x-slot:head><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('Currency') }}</x-table.th><x-table.th align="right">{{ __('Rate') }}</x-table.th><x-table.th>{{ __('Source') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($rates as $r)
                    <tr wire:key="xr-{{ $r->id }}">
                        <x-table.td>@date($r->rate_date)</x-table.td><x-table.td class="font-mono">{{ $r->currency_code }}</x-table.td>
                        <x-table.td align="right">{{ rtrim(rtrim((string) $r->rate, '0'), '.') }}</x-table.td><x-table.td class="text-muted">{{ __(ucfirst($r->source)) }}</x-table.td>
                        <x-table.td align="right">@can('exchange_rates.delete')<x-button variant="ghost" size="sm" wire:click="deleteRate({{ $r->id }})" wire:confirm="{{ __('Delete this rate?') }}">{{ __('Delete') }}</x-button>@endcan</x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <x-card :title="__('Revaluations')" :padding="false">
            <x-table :empty="__('None yet.')">
                <x-slot:head><x-table.th>{{ __('Month') }}</x-table.th><x-table.th>{{ __('Currency') }}</x-table.th><x-table.th align="right">{{ __('Gain / loss') }}</x-table.th></x-slot:head>
                @foreach ($revaluations as $v)
                    <tr wire:key="rv-{{ $v->id }}"><x-table.td>@date($v->revaluation_date)</x-table.td><x-table.td class="font-mono">{{ $v->currency_code }}</x-table.td><x-table.td align="right">@money($v->adjustment)</x-table.td></tr>
                @endforeach
            </x-table>
        </x-card>
    </div>
</div>
