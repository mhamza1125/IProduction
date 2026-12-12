<x-print.layout :title="$title" :heading="__('Purchase Return')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Vendor') }}</strong><br>{{ $return->vendor->name }}<br><strong>{{ __('Goods receipt:') }}</strong> {{ $return->receipt->number }}<br><strong>{{ __('Reason:') }}</strong> {{ $return->reason }}</td>
            <td><strong>{{ __('Return No:') }}</strong> {{ $return->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($return->return_date) }}<br><strong>{{ __('Replacement required:') }}</strong> {{ $return->replacement_required ? 'Yes' : 'No' }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Item') }}</th><th>{{ __('Lot') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Rate') }}</th><th class="num">{{ __('Amount') }}</th></tr>
        @foreach ($return->lines as $l)
            <tr><td>{{ $l->variant->fullLabel() }}</td><td>{{ $l->lot->lot_number }}</td><td class="num">{{ \App\Support\Format::qty($l->quantity) }} {{ $l->variant->item->stockUnit->symbol }}</td>
                <td class="num">{{ \App\Support\Format::money($l->rate, null, 4) }}</td><td class="num">{{ \App\Support\Format::money($l->amount) }}</td></tr>
        @endforeach
        <tr class="totals"><td colspan="4">{{ __('Total') }} {{ base_currency() }}</td><td class="num">{{ \App\Support\Format::money($return->total) }}</td></tr>
    </table>
    <x-slot:signatures>{{ __('Prepared by|Approved by|Received by vendor') }}</x-slot:signatures>
</x-print.layout>
