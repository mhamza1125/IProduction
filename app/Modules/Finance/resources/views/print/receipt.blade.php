<x-print.layout :title="$title" :heading="__('Receipt Voucher')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Received from') }}</strong><br>{{ $receipt->customer->name }}<br>{!! nl2br(e((string) $receipt->customer->billing_address)) !!}</td>
            <td><strong>{{ __('Receipt No:') }}</strong> {{ $receipt->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($receipt->receipt_date) }}<br><strong>{{ __('Deposited to:') }}</strong> {{ $receipt->moneyAccount->name }}<br><strong>{{ __('Reference:') }}</strong> {{ $receipt->reference }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Line') }}</th><th class="num">{{ $receipt->currency_code }}</th></tr>
        <tr><td>{{ __('Net received') }}</td><td class="num">{{ \App\Support\Format::money($receipt->net_received) }}</td></tr>
        @foreach ($receipt->deductions as $d)<tr><td>{{ __('Deduction:') }} {{ $d->account->name }} {{ $d->memo }}</td><td class="num">{{ \App\Support\Format::money($d->amount) }}</td></tr>@endforeach
        <tr class="totals"><td>{{ __('Amount cleared') }}</td><td class="num">{{ \App\Support\Format::money($receipt->amount) }}</td></tr>
    </table>
    @if ($receipt->allocations->isNotEmpty())
        <table class="lines">
            <tr><th>{{ __('Invoice') }}</th><th class="num">{{ __('Amount') }}</th></tr>
            @foreach ($receipt->allocations as $a)<tr><td>{{ $a->receivable?->getAttribute('number') }}</td><td class="num">{{ \App\Support\Format::money($a->amount) }}</td></tr>@endforeach
            <tr class="totals"><td>{{ __('Advance (unallocated') }})</td><td class="num">{{ \App\Support\Format::money($receipt->unallocated()) }}</td></tr>
        </table>
    @endif
    @if ($receipt->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $receipt->notes }}</p>@endif
    <x-slot:signatures>{{ __('Prepared by|Approved by|Received by') }}</x-slot:signatures>
</x-print.layout>
