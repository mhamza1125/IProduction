<div>
    <x-page-header :title="$heading" :description="$blurb">
        @if ($create) @can($perm.'.create') <x-button :href="route($create)" icon="plus">{{ __('New') }}</x-button> @endcan @endif
    </x-page-header>
    @if ($headerPartial) @include($headerPartial) @endif
    @isset($createForm) @include($createForm) @endisset
    <x-card :padding="false">
        <x-table.toolbar :placeholder="$searchPlaceholder" dates :export="auth()->user()->can($perm.'.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>@foreach ($statusOptions as $s)<option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach
            </select>
            @if ($cfEntity)<x-custom-fields.filters :entity="$cfEntity" />@endif
        </x-table.toolbar>
        <x-table :empty="__('Nothing here yet.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th :sortable="$dateColumn" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                @foreach ($columns as $label => $fn)<x-table.th :align="in_array($label, $right, true) ? 'right' : 'left'">{{ $label }}</x-table.th>@endforeach
                <x-table.th>{{ __('Status') }}</x-table.th>
                @if ($cfEntity)<x-custom-fields.heads :entity="$cfEntity" />@endif
            </x-slot:head>
            @if ($cfEntity) @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($rows)) @endif
            @foreach ($rows as $row)
                <tr wire:key="r-{{ $row->id }}">
                    <x-table.td class="font-mono"><a href="{{ route($show, $row) }}" wire:navigate class="text-link hover:underline">{{ $row->number }}</a></x-table.td>
                    <x-table.td>@date($row->getAttribute($dateColumn))</x-table.td>
                    @foreach ($columns as $label => $fn)<x-table.td :align="in_array($label, $right, true) ? 'right' : 'left'">{{ $fn($row) }}</x-table.td>@endforeach
                    <x-table.td><x-status :status="$row->status" /></x-table.td>
                    @if ($cfEntity)<x-custom-fields.cells :entity="$cfEntity" :model="$row" />@endif
                </tr>
            @endforeach
        </x-table>
        @if ($rows->hasPages()) <div class="border-t border-line px-4 py-3">{{ $rows->links() }}</div> @endif
    </x-card>
</div>
