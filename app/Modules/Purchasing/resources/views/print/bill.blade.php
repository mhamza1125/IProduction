<x-print.layout :title="$title" :heading="__('Purchase Invoice')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Vendor') }}</strong><br>{{ $bill->vendor->name }}@if ($bill->vendor->address)<br>{!! nl2br(e((string) $bill->vendor->address)) !!}@endif<br><strong>{{ __('Vendor invoice:') }}</strong> {{ $bill->vendor_invoice_number }}</td>
            <td><strong>{{ __('Bill No:') }}</strong> {{ $bill->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($bill->bill_date) }}<br><strong>{{ __('Due:') }}</strong> {{ \App\Support\Format::date($bill->due_date) }}<br><strong>{{ __('Status:') }}</strong> {{ \Illuminate\Support\Str::headline($bill->status) }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Item') }}</th><th>{{ __('Goods receipt') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Rate') }}</th><th class="num">{{ __('Amount') }}</th></tr>
        @foreach ($bill->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->isExpense() ? trim(($l->account?->name ?? '').($l->description ? ' · '.$l->description : '')) : $l->variant?->fullLabel() }}</td><td>{{ $l->receiptLine?->receipt?->number }}</td>
                <td class="num">{{ \App\Support\Format::qty($l->quantity) }} {{ $l->variant?->item->stockUnit->symbol }}</td>
                <td class="num">{{ \App\Support\Format::money($l->rate, null, 4) }}</td><td class="num">{{ \App\Support\Format::money($l->amount) }}</td></tr>
        @endforeach
        <tr><td colspan="5" class="num">{{ __('Goods') }}</td><td class="num">{{ \App\Support\Format::money($bill->goods_amount) }}</td></tr>
        @if ((float) $bill->tax_amount)<tr><td colspan="5" class="num">{{ __('Tax') }}</td><td class="num">{{ \App\Support\Format::money($bill->tax_amount) }}</td></tr>@endif
        @if ((float) $bill->charges_amount)<tr><td colspan="5" class="num">{{ __('Charges') }}</td><td class="num">{{ \App\Support\Format::money($bill->charges_amount) }}</td></tr>@endif
        @if ((float) $bill->deductions_amount)<tr><td colspan="5" class="num">{{ __('Deductions') }}</td><td class="num">−{{ \App\Support\Format::money($bill->deductions_amount) }}</td></tr>@endif
        <tr class="totals"><td colspan="5">{{ __('Total') }} {{ base_currency() }}</td><td class="num">{{ \App\Support\Format::money($bill->total) }}</td></tr>
        @if ((float) $bill->paid_amount)<tr><td colspan="5" class="num">{{ __('Paid') }}</td><td class="num">{{ \App\Support\Format::money($bill->paid_amount) }}</td></tr>
            <tr><td colspan="5" class="num">{{ __('Balance') }}</td><td class="num">{{ \App\Support\Format::money(\App\Support\Decimal::sub($bill->total, $bill->paid_amount)) }}</td></tr>@endif
    </table>
    @if ($bill->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $bill->notes }}</p>@endif
    <x-slot:signatures>{{ __('Checked by|Approved by|Accounts') }}</x-slot:signatures>
</x-print.layout>
