<x-print.layout :title="$title" :heading="__('Product Travel Card')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Item') }}</strong><br>{{ $ptc->variant->fullLabel() }}<br><strong>{{ __('Planned:') }}</strong> {{ \App\Support\Format::qty($ptc->planned_qty) }} {{ $ptc->variant->item->stockUnit->symbol }}<br><strong>{{ __('Route:') }}</strong> {{ $ptc->route->name }}@if ($ptc->orderLine)<br><strong>{{ __('Order:') }}</strong> {{ $ptc->orderLine->order->number }} · {{ $ptc->orderLine->order->customer->name }}@endif</td>
            <td><strong>{{ __('PTC No:') }}</strong> {{ $ptc->number }}<br><strong>{{ __('Start:') }}</strong> {{ \App\Support\Format::date($ptc->start_date) }}<br><strong>{{ __('Target:') }}</strong> {{ \App\Support\Format::date($ptc->target_date) }}<br><strong>{{ __('Responsible:') }}</strong> {{ $ptc->responsible?->name }}<br><strong>{{ __('Output lot:') }}</strong> {{ $ptc->outputLot?->lot_number }}@if ($ptc->parent)<br><strong>{{ __('Parent:') }}</strong> {{ $ptc->parent->number }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Stage') }}</th><th class="num">{{ __('Issued') }}</th><th class="num">{{ __('Received') }}</th><th class="num">{{ __('Rejected') }}</th><th>{{ __('Worker / sign') }}</th><th>{{ __('Date') }}</th></tr>
        @foreach ($stages as $s)
            <tr><td>{{ $s->sequence }}</td><td>{{ $s->stage->name }}@if ($s->is_skipped) ({{ __('skipped:') }} {{ $s->skip_reason }})@endif</td>
                <td class="num">{{ \App\Support\Format::qty($s->issued_qty) }}</td><td class="num">{{ \App\Support\Format::qty($s->received_qty) }}</td><td class="num">{{ \App\Support\Format::qty($s->rejected_qty) }}</td>
                <td style="min-width:120px">{{ $transactions->where('ptc_stage_id', $s->id)->map->workerName()->filter()->unique()->implode(', ') }}</td><td></td></tr>
        @endforeach
    </table>
    @if ($reconciliation->isNotEmpty())
        <h3>{{ __('Material') }}</h3>
        <table class="lines">
            <tr><th>{{ __('Material') }}</th><th class="num">{{ __('Expected') }}</th><th class="num">{{ __('Issued + extra') }}</th><th class="num">{{ __('Consumed') }}</th><th class="num">{{ __('Returned') }}</th><th class="num">{{ __('Wastage') }}</th><th class="num">{{ __('Held') }}</th></tr>
            @php($names = $materials->keyBy('item_variant_id'))
            @foreach ($reconciliation as $r)
                <tr><td>{{ $names[$r['variant_id']]?->variant->fullLabel() ?? \App\Modules\Catalog\Models\ItemVariant::withTrashed()->find($r['variant_id'])?->fullLabel() }}</td>
                    <td class="num">{{ \App\Support\Format::qty($r['expected']) }}</td><td class="num">{{ \App\Support\Format::qty(\App\Support\Decimal::add($r['issued'], $r['extra'], 4)) }}</td>
                    <td class="num">{{ \App\Support\Format::qty($r['consumed']) }}</td><td class="num">{{ \App\Support\Format::qty($r['returned']) }}</td><td class="num">{{ \App\Support\Format::qty($r['wastage']) }}</td><td class="num">{{ \App\Support\Format::qty($r['held']) }}</td></tr>
            @endforeach
        </table>
    @endif
    <p><strong>{{ __('Released to store:') }}</strong> {{ \App\Support\Format::qty($ptc->released_qty) }}</p>
    @if ($ptc->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $ptc->notes }}</p>@endif
    <x-slot:signatures>{{ __('Production supervisor|Quality check|Store') }}</x-slot:signatures>
</x-print.layout>
