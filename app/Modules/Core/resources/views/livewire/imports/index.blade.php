<div>
    <x-page-header :title="__('Import data')" :description="__('Load items, units, BOMs, customers, vendors, employees or a price list from a CSV or Excel file. Rows are matched by code: existing codes are updated, new codes created. Opening balances and stock are imported under Opening Balances.')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('File')">
            <form wire:submit="check" class="space-y-4">
<x-form-errors :for="['type', 'file']" />
                <x-select :label="__('What to import')" wire:model.live="type" :options="$types" :placeholder="__('Choose…')" />
                @if ($current)
                    <p class="text-sm"><a href="{{ route('core.imports.template', [$type, 'csv']) }}" class="text-link hover:underline">{{ __('CSV template') }}</a> · <a href="{{ route('core.imports.template', [$type, 'xlsx']) }}" class="text-link hover:underline">{{ __('Excel template') }}</a></p>
                    <input type="file" wire:model="file" accept=".csv,.xlsx,.xls" aria-label="{{ __('File') }}" class="text-sm">
                    @error('file')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    @can('imports.create')
                        <div class="flex gap-2">
                            <x-button type="submit" variant="secondary">{{ __('Check file') }}</x-button>
                            @if ($plan && $plan['errors'] === 0)<x-button type="button" wire:click="import" wire:confirm="{{ __('Import this file now?') }}">{{ __('Import') }}</x-button>@endif
                        </div>
                    @endcan
                @endif
            </form>
        </x-card>
        @if ($current)
            <x-card :title="__('Columns')" class="lg:col-span-2">
                <dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    @foreach (app(\App\Support\Imports\MasterImports::class)->columns($current) as $col => $help)
                        <div><dt class="inline font-mono">{{ $col }}</dt>@if (in_array($col, $current->required(), true)) <span class="text-danger">*</span>@endif <dd class="inline text-muted">— {{ __($help) }}</dd></div>
                    @endforeach
                </dl>
            </x-card>
        @endif
    </div>

    @if ($plan)
        <x-card :title="__('Check: :c to create, :u to update, :e with errors', ['c' => $plan['creates'], 'u' => $plan['updates'], 'e' => $plan['errors']])" :padding="false" class="mt-6">
            <x-table>
                <x-slot:head><x-table.th>{{ __('Line') }}</x-table.th><x-table.th>{{ __('Code') }}</x-table.th><x-table.th>{{ __('Result') }}</x-table.th><x-table.th>{{ __('Problems') }}</x-table.th></x-slot:head>
                @foreach ($plan['rows'] as $row)
                    <tr wire:key="ir-{{ $row['line'] }}">
                        <x-table.td>{{ $row['line'] }}</x-table.td>
                        <x-table.td class="font-mono">{{ $row['code'] }}</x-table.td>
                        <x-table.td><x-badge :color="$row['action'] === 'error' ? 'red' : ($row['action'] === 'create' ? 'green' : 'blue')">{{ __(ucfirst($row['action'])) }}</x-badge></x-table.td>
                        <x-table.td class="text-danger">@foreach ($row['errors'] as $col => $msg)<div><span class="font-mono">{{ $col }}</span>: {{ $msg }}</div>@endforeach</x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    @endif

    <x-card :title="__('Recent imports')" :padding="false" class="mt-6">
        <x-table :empty="__('No imports yet.')">
            <x-slot:head><x-table.th>{{ __('When') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th><x-table.th>{{ __('File') }}</x-table.th><x-table.th align="right">{{ __('Created') }}</x-table.th><x-table.th align="right">{{ __('Updated') }}</x-table.th><x-table.th>{{ __('By') }}</x-table.th></x-slot:head>
            @foreach ($history as $h)
                <tr wire:key="ih-{{ $h->id }}"><x-table.td>{{ \App\Support\Format::datetime(\Carbon\Carbon::parse($h->created_at)) }}</x-table.td><x-table.td>{{ $h->type }}</x-table.td><x-table.td>{{ $h->file_name }}</x-table.td><x-table.td align="right">{{ $h->created_count }}</x-table.td><x-table.td align="right">{{ $h->updated_count }}</x-table.td><x-table.td>{{ $h->user }}</x-table.td></tr>
            @endforeach
        </x-table>
    </x-card>
</div>
