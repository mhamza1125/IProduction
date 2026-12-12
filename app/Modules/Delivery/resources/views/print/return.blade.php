<x-print.layout :title="$title" :heading="__('Delivery Return')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Customer') }}</strong><br>{{ $return->customer->name }}</td>
            <td><strong>{{ __('Return No:') }}</strong> {{ $return->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($return->return_date) }}<br><strong>{{ __('Delivery:') }}</strong> {{ $return->deliveryLine->delivery->number }}<br><strong>{{ __('Order:') }}</strong> {{ $return->deliveryLine->orderLine->order->number }}@if ($return->invoiceLine)<br><strong>{{ __('Invoice:') }}</strong> {{ $return->invoiceLine->invoice->number }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Item') }}</th><th>{{ __('Lot') }}</th><th class="num">{{ __('Quantity') }}</th><th>{{ __('Reason') }}</th><th>{{ __('Replacement') }}</th></tr>
        <tr><td>{{ $return->deliveryLine->variant->fullLabel() }}</td><td>{{ $return->lot->lot_number }}</td><td class="num">{{ \App\Support\Format::qty($return->quantity) }}</td><td>{{ $return->reason }}</td><td>{{ $return->replacement_required ? 'Required' : 'No' }}</td></tr>
    </table>
    @if ($return->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $return->notes }}</p>@endif
    <x-slot:signatures>{{ __('Received by|Inspected by') }}</x-slot:signatures>
</x-print.layout>
