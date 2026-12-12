<div>
    <x-page-header :title="$batch->typeLabel().' · '.$batch->number" :description="'Opening date '.\App\Support\Format::date($batch->batch_date).' · '.$batch->file_name.' · '.$batch->row_count.' rows'" />
    <div class="mb-6 flex flex-wrap items-center gap-2">
        @if ($batch->error_count === 0 || ! $batch->isDraft())
            <x-document-actions :document="$batch" />
        @else
            <x-status :status="$batch->status" />
            <x-badge color="red">{{ $batch->error_count }} {{ __('rows with errors: fix the data or the file, then re-check') }}</x-badge>
            @can('opening.cancel') <x-document-actions :document="$batch" /> @endcan
        @endif
        @if ($batch->isDraft())
            @can('opening.create') <x-button variant="secondary" wire:click="revalidate">{{ __('Re-check rows') }}</x-button> @endcan
            @can('opening.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete this draft import?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-card :title="__('Preview')" :padding="false" class="xl:col-span-2">
            <div class="border-b border-line px-4 py-2"><x-checkbox wire:model.live="errorsOnly" :label="__('Only rows with errors')" /></div>
            <x-table :empty="__('No rows.')">
                <x-slot:head><x-table.th>{{ __('Row') }}</x-table.th>@foreach ($columns as $c => $hint)<x-table.th>{{ str_replace('_', ' ', $c) }}</x-table.th>@endforeach<x-table.th>{{ __('Check') }}</x-table.th></x-slot:head>
                @foreach ($rows as $r)
                    <tr wire:key="or-{{ $r->id }}" @class(['bg-red-50 dark:bg-red-500/10' => $r->errors])>
                        <x-table.td class="text-xs text-subtle">{{ $r->row_number }}</x-table.td>
                        @foreach ($columns as $c => $hint)<x-table.td class="text-xs">{{ $r->data[$c] ?? '' }}</x-table.td>@endforeach
                        <x-table.td class="text-xs">@if ($r->errors)<span class="text-danger">{{ implode(' ', $r->errors) }}</span>@else<span class="text-success">{{ __('OK') }}</span>@endif</x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
        <div class="space-y-6">
            <x-card :title="__('Control totals')" :description="__('Totals from the old system, per currency, for the cutover report.')">
                <form wire:submit="saveControls" class="grid gap-2">
<x-form-errors />
                    @foreach ($controls as $cur => $amount)<x-input :label="$cur" type="number" step="any" wire:model="controls.{{ $cur }}" />@endforeach
                    <x-input :label="'Add currency (e.g. '.base_currency().', USD)'" wire:model="newCurrency" maxlength="3" />
                    @error('controls') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    @can('opening.create') <x-button type="submit" size="sm" variant="secondary">{{ __('Save control totals') }}</x-button> @endcan
                </form>
                @if ($batch->totals)
                    <dl class="mt-4 grid gap-1 border-t border-line pt-3 text-sm">
                        @foreach ($batch->totals as $cur => $total)
                            @php($control = $batch->control_totals[$cur] ?? null)
                            <div class="flex justify-between"><dt>{{ __('Imported') }} {{ $cur }}</dt><dd class="tabular">@money($total)</dd></div>
                            @if ($control !== null)<div @class(['flex justify-between', 'text-danger font-semibold' => \App\Support\Decimal::compare($control, $total) !== 0])><dt>{{ __('Difference') }}</dt><dd class="tabular">@money(\App\Support\Decimal::sub($total, $control))</dd></div>@endif
                        @endforeach
                    </dl>
                @endif
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$batch" :key="'n-'.$batch->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$batch" :key="'h-'.$batch->id" /></x-card>
        </div>
    </div>
</div>
