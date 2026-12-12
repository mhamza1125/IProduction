<x-print.layout :title="$title" :heading="__('Packing List')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Consignee') }}</strong><br>{{ $delivery->customer->name }}<br>{!! nl2br(e((string) $delivery->shipping_address)) !!}</td>
            <td><strong>{{ __('Delivery No:') }}</strong> {{ $delivery->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($delivery->delivery_date) }}<br><strong>{{ __('Cartons:') }}</strong> {{ $totals['cartons'] }}<br><strong>{{ __('Pieces:') }}</strong> {{ \App\Support\Format::qty($totals['pieces']) }}<br><strong>{{ __('Gross / net:') }}</strong> {{ $totals['gross'] }} / {{ $totals['net'] }} {{ __('kg') }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Carton') }}</th><th>{{ __('Type · size (cm') }})</th><th>{{ __('Order') }}</th><th>{{ __('Item') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Gross kg') }}</th><th class="num">{{ __('Net kg') }}</th><th>{{ __('Marks') }}</th></tr>
        @foreach ($delivery->packingList?->cartons ?? [] as $c)
            @foreach ($c->lines as $j => $cl)
                <tr>
                    @if ($j === 0)<td rowspan="{{ $c->lines->count() }}">{{ $c->carton_number }}</td><td rowspan="{{ $c->lines->count() }}">{{ $c->carton_type }}@if ($c->length) {{ (float) $c->length }}×{{ (float) $c->width }}×{{ (float) $c->height }}@endif</td>@endif
                    <td>{{ $cl->deliveryLine->orderLine->order->number }}</td><td>{{ $cl->deliveryLine->variant->fullLabel() }}</td><td class="num">{{ \App\Support\Format::qty($cl->quantity) }}</td>
                    @if ($j === 0)<td rowspan="{{ $c->lines->count() }}" class="num">{{ $c->gross_weight !== null ? (float) $c->gross_weight : '' }}</td><td rowspan="{{ $c->lines->count() }}" class="num">{{ $c->net_weight !== null ? (float) $c->net_weight : '' }}</td><td rowspan="{{ $c->lines->count() }}">{{ $c->marks }}</td>@endif
                </tr>
            @endforeach
        @endforeach
        <tr class="totals"><td colspan="4">{{ $totals['cartons'] }} {{ __('cartons') }}</td><td class="num">{{ \App\Support\Format::qty($totals['pieces']) }}</td><td class="num">{{ $totals['gross'] }}</td><td class="num">{{ $totals['net'] }}</td><td></td></tr>
    </table>
    <x-slot:signatures>{{ __('Packed by|Checked by') }}</x-slot:signatures>
</x-print.layout>
