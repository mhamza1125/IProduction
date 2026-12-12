<div>
    <x-page-header :title="__('Rejections')" :description="__('Rejected pieces stay in Rejected status at their stage until a decision is posted: rework, scrap, sell or recover a charge.')" />
    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search number, SKU, reason…')" dates :export="auth()->user()->can('rejections.export')">
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All') }}</option><option value="open">{{ __('Open') }}</option><option value="decided">{{ __('Decided') }}</option>
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No rejections.')">
            <x-slot:head>
                <x-table.th sortable="number" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Number') }}</x-table.th>
                <x-table.th sortable="rejection_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Date') }}</x-table.th>
                <x-table.th>{{ __('Item · stage') }}</x-table.th><x-table.th>{{ __('Source') }}</x-table.th>
                <x-table.th sortable="quantity" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Qty') }}</x-table.th>
                <x-table.th align="right">{{ __('Decided') }}</x-table.th><x-table.th>{{ __('Reason') }}</x-table.th><x-table.th>{{ __('Responsible') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th>
            </x-slot:head>
            @foreach ($rejections as $r)
                <tr wire:key="rj-{{ $r->id }}">
                    <x-table.td class="font-mono"><a href="{{ route('production.rejections.show', $r) }}" wire:navigate class="text-link hover:underline">{{ $r->number }}</a></x-table.td>
                    <x-table.td>@date($r->rejection_date)</x-table.td>
                    <x-table.td>{{ $r->variant->sku }}@if ($r->stage) · {{ $r->stage->name }}@endif</x-table.td>
                    <x-table.td class="font-mono text-xs">{{ $r->ptc?->number ?? $r->job?->number ?? 'Store' }}</x-table.td>
                    <x-table.td align="right">@qty($r->quantity)</x-table.td><x-table.td align="right">@qty($r->decided_qty)</x-table.td>
                    <x-table.td class="text-xs">{{ $r->reason }}</x-table.td><x-table.td>{{ $r->responsible?->name }}</x-table.td>
                    <x-table.td><x-status :status="$r->status" /></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($rejections->hasPages()) <div class="border-t border-line px-4 py-3">{{ $rejections->links() }}</div> @endif
    </x-card>
</div>
