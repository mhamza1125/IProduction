<x-print.layout :title="$title" :heading="__('Journal Voucher')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Description') }}</strong><br>{{ $voucher->description }}</td>
            <td><strong>{{ __('JV No:') }}</strong> {{ $voucher->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($voucher->voucher_date) }}<br><strong>{{ __('Currency:') }}</strong> {{ $voucher->currency_code }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Account') }}</th><th>{{ __('Party') }}</th><th>{{ __('Memo') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th></tr>
        @foreach ($voucher->lines as $l)
            <tr><td>{{ $l->moneyAccount?->name ?? ($l->account?->code.' '.$l->account?->name) }}</td><td>{{ $l->party?->getAttribute('name') }}@if ($l->deduct_from_payroll) ({{ __('payroll deduction') }})@endif</td><td>{{ $l->memo }}</td>
                <td class="num">{{ (float) $l->debit ? \App\Support\Format::money($l->debit) : '' }}</td><td class="num">{{ (float) $l->credit ? \App\Support\Format::money($l->credit) : '' }}</td></tr>
        @endforeach
        <tr class="totals"><td colspan="3">{{ __('Total') }}</td><td class="num">{{ \App\Support\Format::money($voucher->total) }}</td><td class="num">{{ \App\Support\Format::money($voucher->total) }}</td></tr>
    </table>
    <x-slot:signatures>{{ __('Prepared by|Checked by|Approved by') }}</x-slot:signatures>
</x-print.layout>
