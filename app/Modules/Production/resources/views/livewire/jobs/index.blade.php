<div>
    <x-page-header :title="__('Contractor jobs')" :description="__('Work given to contractors. Material at a contractor is still company stock.')">
        @can('contractor_jobs.create') <x-button :href="route('production.jobs.create')" icon="plus">{{ __('New job') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, contractor…')" dates :export="auth()->user()->can('contractor_jobs.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $s)<option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No contractor jobs.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="job_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Contractor') }}</x-table.th><x-table.th>{{ __('Output') }}</x-table.th>
                <x-table.th sortable="due_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Due') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($jobs as $j)
                <tr wire:key="cj-{{ $j->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('production.jobs.show', $j) }}" wire:navigate class="text-link hover:underline">{{ $j->number }}</a></x-table.td>
                    <x-table.td>@date($j->job_date)</x-table.td>
                    <x-table.td>{{ $j->contractor->name }}</x-table.td>
                    <x-table.td class="text-xs">@foreach ($j->lines as $l)<div>{{ $l->variant->sku }}: @qty($l->received_qty) / @qty($l->quantity)</div>@endforeach</x-table.td>
                    <x-table.td @class(['text-danger font-medium' => $j->isOpen() && $j->due_date?->isPast()])>@date($j->due_date)</x-table.td>
                    <x-table.td><x-status :status="$j->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($jobs->hasPages()) <div class="border-t border-line px-4 py-3">{{ $jobs->links() }}</div> @endif
    </x-card>
</div>
