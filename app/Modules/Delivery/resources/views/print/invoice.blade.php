@php
    $country = regional()->country();
    $export = $invoice->incoterm || $invoice->lines->contains(fn ($l) => $l->variant->item->hs_code);
    $hasTax = $invoice->lines->contains(fn ($l) => $l->tax_rate !== null);
    $shipping = array_filter([
        'Incoterm' => $invoice->incoterm ? trim($invoice->incoterm.' '.$invoice->incoterm_place) : null,
        'Port of loading' => $invoice->port_of_loading, 'Port of discharge' => $invoice->port_of_discharge, 'Final destination' => $invoice->final_destination,
        'Vessel / flight' => $invoice->vessel_flight, 'Container no.' => $invoice->container_no,
        'BL / AWB' => $invoice->bl_awb_no ? $invoice->bl_awb_no.($invoice->bl_awb_date ? ' · '.\App\Support\Format::date($invoice->bl_awb_date) : '') : null,
    ]);
    // Country pack export fields (Pakistan: FI number, GD number and date).
    foreach (regional()->pack()->exportFields() as $field) {
        $packValue = $invoice->export_fields[$field->key] ?? null;
        $shipping[$field->label] = $packValue !== null && $field->type === 'date' ? \App\Support\Format::date($packValue) : $packValue;
    }
    $shipping = array_filter($shipping);
@endphp
<x-print.layout :title="$title" :heading="__('Commercial Invoice')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Buyer') }}</strong><br>{{ $invoice->customer->name }}@if ($invoice->customer->company)<br>{{ $invoice->customer->company }}@endif<br>{!! nl2br(e((string) $invoice->customer->billing_address)) !!}<br>{{ $invoice->customer->country }}@php($ids = \App\Support\Regional\Regional::summary(regional()->pack()->taxIdFields('customer'), $invoice->customer->tax_ids, printedOnly: true))@if ($ids !== '')<br>{{ $ids }}@endif
                @if ($invoice->consignee)<br><br><strong>{{ __('Consignee') }}</strong><br>{!! nl2br(e($invoice->consignee)) !!}@endif
                @if ($invoice->notify_party)<br><br><strong>{{ __('Notify party') }}</strong><br>{!! nl2br(e($invoice->notify_party)) !!}@endif</td>
            <td><strong>{{ __('Invoice No:') }}</strong> {{ $invoice->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($invoice->invoice_date) }}<br><strong>{{ __('Due:') }}</strong> {{ \App\Support\Format::date($invoice->due_date) }}<br><strong>{{ __('Terms:') }}</strong> {{ $invoice->payment_terms }}<br><strong>{{ __('Currency:') }}</strong> {{ $invoice->currency_code }}@if ($invoice->incoterm)<br><strong>{{ __('Incoterm:') }}</strong> {{ trim($invoice->incoterm.' '.$invoice->incoterm_place) }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Item') }}</th>@if ($export)<th>{{ __('HS code') }}</th><th>{{ __('Origin') }}</th>@endif<th>{{ __('Order · delivery') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Discount') }}</th>@if ($hasTax)<th class="num">{{ __('Tax') }}</th>@endif<th class="num">{{ __('Amount') }}</th></tr>
        @foreach ($invoice->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->variant->fullLabel() }}@if ($l->description)<br><small>{{ $l->description }}</small>@endif</td>
                @if ($export)<td>{{ $l->variant->item->hs_code }}</td><td>{{ $l->variant->item->origin_country ?: $country }}</td>@endif
                <td>{{ $l->orderLine->order->number }}@if ($l->orderLine->order->customer_po_number) ({{ __('PO') }} {{ $l->orderLine->order->customer_po_number }})@endif · {{ $l->deliveryLine->delivery->number }}</td>
                <td class="num">{{ \App\Support\Format::qty($l->quantity) }} {{ $l->variant->item->stockUnit->symbol }}</td><td class="num">{{ \App\Support\Format::money($l->unit_price, null, 4) }}</td>
                <td class="num">{{ $l->discount ? \App\Support\Format::money($l->discount) : '' }}</td>
                @if ($hasTax)<td class="num">{{ $l->tax_rate !== null ? (float) $l->tax_rate.'% '.\App\Support\Format::money($l->tax_amount) : '' }}</td>@endif
                <td class="num">{{ \App\Support\Format::money($l->amount) }}</td></tr>
        @endforeach
        @php($span = 6 + ($hasTax ? 1 : 0) + ($export ? 2 : 0))
        <tr><td colspan="{{ $span }}" class="num">{{ __('Subtotal') }}</td><td class="num">{{ \App\Support\Format::money($invoice->subtotal) }}</td></tr>
        @if ((float) $invoice->discount_total)<tr><td colspan="{{ $span }}" class="num">{{ __('Discount') }}</td><td class="num">−{{ \App\Support\Format::money($invoice->discount_total) }}</td></tr>@endif
        @if ((float) $invoice->tax_total)<tr><td colspan="{{ $span }}" class="num">{{ __('Tax') }}</td><td class="num">{{ \App\Support\Format::money($invoice->tax_total) }}</td></tr>@endif
        <tr class="totals"><td colspan="{{ $span }}">{{ __('Total') }} {{ $invoice->currency_code }}</td><td class="num">{{ \App\Support\Format::money($invoice->total) }}</td></tr>
    </table>
    @if ($shipping !== [])
        <table class="meta" style="margin-top:10px">
            @foreach (array_chunk($shipping, 2, true) as $pair)
                <tr>@foreach ($pair as $label => $value)<td style="width:50%"><strong>{{ $label }}:</strong> {{ $value }}</td>@endforeach</tr>
            @endforeach
        </table>
    @endif
    @if ($invoice->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $invoice->notes }}</p>@endif
    <x-print.trade-terms :marks="$invoice->shipping_marks" :origin-statement="$export" />
    <x-slot:signatures>{{ __('Prepared by|Authorised signature') }}</x-slot:signatures>
</x-print.layout>
