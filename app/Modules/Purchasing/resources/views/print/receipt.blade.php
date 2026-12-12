<x-print.layout :title="$title" :heading="__('Goods Receipt')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Vendor') }}</strong><br>{{ $receipt->vendor->name }}<br><strong>{{ __('PO:') }}</strong> {{ $receipt->order->number }}<br><strong>{{ __('Vendor delivery note:') }}</strong> {{ $receipt->vendor_delivery_note }}</td>
            <td><strong>{{ __('GRN No:') }}</strong> {{ $receipt->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($receipt->receipt_date) }}<br><strong>{{ __('Received by:') }}</strong> {{ $receipt->receiver?->name }}<br><strong>{{ __('Status:') }}</strong> {{ \Illuminate\Support\Str::headline($receipt->status) }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Item') }}</th><th class="num">{{ __('Ordered') }}</th><th class="num">{{ __('Received') }}</th><th class="num">{{ __('Accepted') }}</th><th class="num">{{ __('Rejected') }}</th><th>{{ __('Lot') }}</th><th>{{ __('Location') }}</th></tr>
        @foreach ($receipt->lines as $l)
            <tr><td>{{ $l->variant->fullLabel() }}</td><td class="num">{{ \App\Support\Format::qty($l->ordered_qty) }} {{ $l->orderLine->unit->symbol }}</td>
                <td class="num">{{ \App\Support\Format::qty($l->received_qty) }}</td><td class="num">{{ \App\Support\Format::qty($l->accepted_qty) }}</td>
                <td class="num">{{ \App\Support\Format::qty($l->rejected_qty) }}</td><td>{{ $l->lot?->lot_number }}</td><td>{{ $l->location->name }}</td></tr>
        @endforeach
    </table>
    @if ($receipt->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $receipt->notes }}</p>@endif
    <x-slot:signatures>{{ __('Received by|Checked by|Store in-charge') }}</x-slot:signatures>
</x-print.layout>
