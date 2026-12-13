<div>
    <x-page-header :title="__('PTCs')" :description="__('Product Travel Cards: every production job, from material issue to release.')">
        @can('ptcs.create') <x-button :href="route('production.ptcs.create')" icon="plus">{{ __('New PTC') }}</x-button> @endcan
    </x-page-header>
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, SKU, order…')" dates :export="auth()->user()->can('ptcs.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $s)<option value="{{ $s }}">{{ \Illuminate\Support\Str::headline($s) }}</option>@endforeach
            </select>
            <x-checkbox wire:model.live="late" :label="__('Late only')" />
            <x-custom-fields.filters entity="ptc" />
        </x-table.toolbar>
        <x-table :empty="__('No PTCs.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="start_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Start') }}</x-table.th>
                <x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Order') }}</x-table.th>
                <x-table.th sortable="planned_qty" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Planned') }}</x-table.th>
                <x-table.th align="right">{{ __('Released') }}</x-table.th>
                <x-table.th sortable="target_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Target') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            <x-custom-fields.heads entity="ptc" /></x-slot:head>
            @php(app(\App\Modules\Core\Services\CustomFields::class)->prime($ptcs))
            @foreach ($ptcs as $p)
                <tr wire:key="ptc-{{ $p->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('production.ptcs.show', $p) }}" wire:navigate class="text-link hover:underline">{{ $p->number }}</a>@if ($p->parent)<div class="text-xs text-subtle">{{ __('child of') }} {{ $p->parent->number }}</div>@endif</x-table.td>
                    <x-table.td>@date($p->start_date)</x-table.td>
                    <x-table.td wide>{{ $p->variant->fullLabel() }}</x-table.td>
                    <x-table.td>@if ($p->orderLine)<span class="font-mono text-xs">{{ $p->orderLine->order->number }}</span> · {{ $p->orderLine->order->customer->name }}@else <span class="text-subtle">{{ __('Stock') }}</span> @endif</x-table.td>
                    <x-table.td align="right">@qty($p->planned_qty)</x-table.td>
                    <x-table.td align="right">@qty($p->released_qty)</x-table.td>
                    <x-table.td @class(['text-danger font-medium' => ! $p->isFinished() && $p->target_date?->isPast()])>@date($p->target_date)</x-table.td>
                    <x-table.td><x-status :status="$p->status" /></x-table.td>
                <x-custom-fields.cells entity="ptc" :model="$p" /></tr>
            @endforeach
        </x-table>
        @if ($ptcs->hasPages()) <div class="border-t border-line px-4 py-3">{{ $ptcs->links() }}</div> @endif
    </x-card>
</div>
