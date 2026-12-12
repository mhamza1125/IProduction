<x-print.layout :title="$title" :heading="__('Purchase Order')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Vendor') }}</strong><br>{{ $order->vendor->name }}<br>{!! nl2br(e((string) $order->vendor->address)) !!}<br>{{ $order->vendor->phone }} @php($ids = \App\Support\Regional\Regional::summary(regional()->pack()->taxIdFields('vendor'), $order->vendor->tax_ids, printedOnly: true))@if ($ids !== '') · {{ $ids }} @endif</td>
            <td><strong>{{ __('PO No:') }}</strong> {{ $order->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($order->order_date) }}<br><strong>{{ __('Expected:') }}</strong> {{ \App\Support\Format::date($order->expected_date) }}<br><strong>{{ __('Terms:') }}</strong> {{ $order->payment_terms }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Item') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Rate') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Expected') }}</th></tr>
        @foreach ($order->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->variant->fullLabel() }}@if ($l->description)<br><small>{{ $l->description }}</small>@endif</td>
                <td class="num">{{ \App\Support\Format::qty($l->quantity) }}</td><td>{{ $l->unit->symbol }}</td>
                <td class="num">{{ \App\Support\Format::money($l->rate, null, 4) }}</td><td class="num">{{ \App\Support\Format::money($l->amount) }}</td>
                <td>{{ \App\Support\Format::date($l->expected_date) }}</td></tr>
        @endforeach
        <tr class="totals"><td colspan="5">{{ __('Total') }} {{ base_currency() }}</td><td class="num">{{ \App\Support\Format::money($order->total) }}</td><td></td></tr>
    </table>
    @if ($order->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $order->notes }}</p>@endif
    <x-slot:signatures>{{ __('Prepared by|Approved by|Vendor acceptance') }}</x-slot:signatures>
</x-print.layout>
