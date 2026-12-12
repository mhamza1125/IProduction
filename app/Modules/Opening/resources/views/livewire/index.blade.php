<div>
    <x-page-header :title="__('Opening balances')" :description="__('Load starting balances from the old system as dated opening documents. Each file is checked row by row; you see a preview with errors and post only when every row is valid. The same file cannot be imported twice.')" />

    @if ($locked)
        <x-card class="mb-6"><p class="text-sm"><x-badge color="green">{{ __('Go-live locked') }}</x-badge> {{ __('on') }} {{ \App\Support\Format::datetime($lockedAt) }}. {{ __('Opening documents are closed; correct balances with normal adjustments, journal vouchers or returns.') }}</p></x-card>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card :title="__('Opening documents')" :padding="false">
                <x-table :empty="__('Nothing imported yet.')">
                    <x-slot:head><x-table.th>{{ __('Number') }}</x-table.th><x-table.th>{{ __('Type') }}</x-table.th><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('File') }}</x-table.th><x-table.th align="right">{{ __('Rows') }}</x-table.th><x-table.th align="right">{{ __('Errors') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th></x-slot:head>
                    @foreach ($batches as $b)
                        <tr wire:key="ob-{{ $b->id }}">
                            <x-table.td class="font-mono"><a href="{{ route('opening.show', $b) }}" wire:navigate class="text-link hover:underline">{{ $b->number }}</a></x-table.td>
                            <x-table.td>{{ $types[$b->type] ?? $b->type }}</x-table.td>
                            <x-table.td>@date($b->batch_date)</x-table.td>
                            <x-table.td class="text-xs">{{ $b->file_name }}</x-table.td>
                            <x-table.td align="right">{{ $b->row_count }}</x-table.td>
                            <x-table.td align="right" @class(['text-danger font-semibold' => $b->error_count > 0])>{{ $b->error_count }}</x-table.td>
                            <x-table.td><x-status :status="$b->status" /></x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
            @can('reports.view') <p class="text-sm"><a href="{{ route('reports.show', 'cutover') }}" wire:navigate class="text-link hover:underline">{{ __('Cutover report') }}</a>: {{ __('imported totals against the old system\'s control totals.') }}</p> @endcan
        </div>
        <div class="space-y-6">
            @if (! $locked)
                @can('opening.create')
                    <x-card :title="__('Import a file')">
                        <form wire:submit="importFile" class="grid gap-3">
<x-form-errors :for="['batch_date', 'file', 'notes', 'type']" />
                            <x-select :label="__('Opening document')" wire:model.live="type" :options="$types" />
                            <x-date-input :label="__('Opening date')" wire:model="batch_date" required />
                            <div>
                                <label class="text-sm font-medium text-muted">{{ __('Excel or CSV file') }}</label>
                                <input type="file" wire:model="file" accept=".xlsx,.xls,.csv" class="mt-1 block w-full text-sm">
                                @error('file') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                            </div>
                            <x-input :label="__('Notes')" wire:model="notes" />
                            <div class="flex items-center justify-between gap-2">
                                @if (isset($types[$type]))<a href="{{ route('opening.template', $type) }}" class="text-sm text-link hover:underline">{{ __('Download template') }}</a>@endif
                                <x-button type="submit">{{ __('Import and check') }}</x-button>
                            </div>
                        </form>
                    </x-card>
                @endcan
                @can('opening.override')
                    <x-card :title="__('Go-live')" :description="__('When every opening document is posted and the cutover report matches, lock go-live. After that no more opening documents can be added, and the period up to the opening date is locked.')">
                        <form wire:submit="lock" class="grid gap-3">
<x-form-errors :for="['lock_reason']" />
                            <x-input :label="__('Reason')" wire:model="lock_reason" />
                            <x-button type="submit" variant="danger" wire:confirm="{{ __('Lock go-live? This cannot be undone here.') }}">{{ __('Lock go-live') }}</x-button>
                        </form>
                    </x-card>
                @endcan
            @endif
            <x-card :title="__('Templates')">
                <ul class="space-y-1 text-sm">@foreach ($types as $key => $label)<li><a href="{{ route('opening.template', $key) }}" class="text-link hover:underline">{{ $label }}</a></li>@endforeach</ul>
            </x-card>
        </div>
    </div>
</div>
