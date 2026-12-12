@php($c = $quote->customer)
<x-print.layout :title="$title" :heading="__('Quotation')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('To') }}</strong><br>{{ $c->name }}@if ($c->company)<br>{{ $c->company }}@endif<br>{!! nl2br(e((string) $c->billing_address)) !!}<br>{{ $c->country }}</td>
            <td><strong>{{ __('Quotation No:') }}</strong> {{ $quote->label() }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($quote->quote_date) }}<br><strong>{{ __('Valid until:') }}</strong> {{ \App\Support\Format::date($quote->valid_until) }}<br><strong>{{ __('Currency:') }}</strong> {{ $quote->currency_code }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Item') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Tax') }} %</th><th class="num">{{ __('Amount') }}</th></tr>
        @foreach ($quote->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->variant->fullLabel() }}@if ($l->description)<br><small>{{ $l->description }}</small>@endif</td>
                <td class="num">{{ \App\Support\Format::qty($l->quantity) }} {{ $l->variant->item->stockUnit->symbol }}</td>
                <td class="num">{{ \App\Support\Format::money($l->unit_price, null, 4) }}</td><td class="num">{{ $l->tax_rate === null ? '' : \App\Support\Decimal::round($l->tax_rate, 2) }}</td><td class="num">{{ \App\Support\Format::money($l->line_total) }}</td></tr>
        @endforeach
        <tr class="totals"><td colspan="5">{{ __('Total') }} {{ $quote->currency_code }}</td><td class="num">{{ \App\Support\Format::money($quote->total) }}</td></tr>
    </table>
    @if ($quote->terms)<p><strong>{{ __('Terms:') }}</strong> {{ $quote->terms }}</p>@endif
    @if ($quote->notes)<p>{{ $quote->notes }}</p>@endif
    <x-slot:signatures>{{ __('Prepared by|Authorised signature|Customer\'s acceptance') }}</x-slot:signatures>
</x-print.layout>
