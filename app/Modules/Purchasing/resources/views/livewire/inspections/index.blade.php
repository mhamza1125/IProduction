<div>
    <x-page-header :title="__('Quality inspections')" :description="__('Goods of items that need inspection wait as Under inspection stock (not usable) until the inspection is recorded.')">
        @can('quality_inspections.edit')
            <x-button variant="secondary" icon="cog" wire:click="$toggle('showSetup')">{{ __('Setup') }}</x-button>
        @endcan
    </x-page-header>

    @if ($showSetup)
        <form wire:submit="saveSetup" class="mb-6">
<x-form-errors />
            <x-card :title="__('Which goods are inspected')" :description="__('Items marked Always inspect, and items of the categories ticked here unless the item says Never inspect.')">
                <div class="grid gap-2 sm:grid-cols-3">
                    @forelse ($categoryOptions as $id => $name)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="categories" value="{{ $id }}" class="size-4 rounded border-line-strong bg-surface"> {{ $name }}</label>
                    @empty
                        <p class="text-sm text-subtle">{{ __('No item categories yet.') }}</p>
                    @endforelse
                </div>
                <div class="mt-4 max-w-sm">
                    <x-select :label="__('Inspection location')" wire:model="location_id" :options="$locations" :placeholder="__('Where the goods are received')" :help="__('Goods wait here; accepted goods move to the location of the receipt.')" />
                </div>
                <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
            </x-card>
        </form>
    @endif

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search receipt, vendor, SKU…')" dates :export="auth()->user()->can('quality_inspections.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="pending">{{ __('Pending') }}</option><option value="done">{{ __('Done') }}</option><option value="">{{ __('All') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No inspections.')">
            <x-slot:head>
                <x-table.th sortable="created_at" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Received') }}</x-table.th>
                <x-table.th>{{ __('Receipt') }}</x-table.th><x-table.th>{{ __('Vendor') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th>
                <x-table.th sortable="quantity" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Qty') }}</x-table.th>
                <x-table.th align="right">{{ __('Accepted') }}</x-table.th><x-table.th align="right">{{ __('Rejected') }}</x-table.th>
                <x-table.th sortable="inspected_on" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Inspected') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($inspections as $i)
                <tr wire:key="qi-{{ $i->id }}">
                    <x-table.td>@date($i->receipt->receipt_date)</x-table.td>
                    <x-table.td class="font-mono"><a href="{{ route('purchasing.inspections.show', $i) }}" wire:navigate class="text-link hover:underline">{{ $i->receipt->number }}</a></x-table.td>
                    <x-table.td>{{ $i->vendor->name }}</x-table.td>
                    <x-table.td>{{ $i->variant->sku }}</x-table.td>
                    <x-table.td align="right">@qty($i->quantity)</x-table.td>
                    <x-table.td align="right">@if ($i->status === 'done')@qty($i->accepted_qty)@endif</x-table.td>
                    <x-table.td align="right">@if ($i->status === 'done')@qty($i->rejected_qty)@endif</x-table.td>
                    <x-table.td>@if ($i->inspected_on)@date($i->inspected_on) · {{ $i->inspector?->name }}@endif</x-table.td>
                    <x-table.td><x-status :status="$i->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($inspections->hasPages()) <div class="border-t border-line px-4 py-3">{{ $inspections->links() }}</div> @endif
    </x-card>
</div>
