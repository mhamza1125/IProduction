<x-print.layout :title="$title" :heading="__('Payment Voucher')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Paid to') }}</strong><br>{{ $payment->payee?->name ?? $payment->expenseAccount?->name }} ({{ \App\Modules\Finance\Models\Payment::KINDS[$payment->payee_kind] }})</td>
            <td><strong>{{ __('Voucher No:') }}</strong> {{ $payment->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($payment->payment_date) }}<br><strong>{{ __('From:') }}</strong> {{ $payment->moneyAccount->name }}<br><strong>{{ __('Method:') }}</strong> {{ $payment->method?->name }} {{ $payment->reference }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Against') }}</th><th class="num">{{ __('Amount') }} ({{ base_currency() }})</th></tr>
        @foreach ($payment->allocations as $a)
            <tr><td>{{ $a->allocatable?->payableLabel() }}</td><td class="num">{{ \App\Support\Format::money($a->amount) }}</td></tr>
        @endforeach
        @if ($payment->payee_kind !== 'expense' && (float) $payment->unallocated() > 0)
            <tr><td>{{ __('Advance') }}</td><td class="num">{{ \App\Support\Format::money($payment->unallocated()) }}</td></tr>
        @endif
        @if ($payment->payee_kind === 'expense')
            <tr><td>{{ $payment->expenseAccount?->name }}</td><td class="num">{{ \App\Support\Format::money($payment->amount) }}</td></tr>
        @endif
        <tr class="totals"><td>{{ __('Total') }}</td><td class="num">{{ \App\Support\Format::money($payment->amount) }}</td></tr>
    </table>
    @if ($payment->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $payment->notes }}</p>@endif
    <x-slot:signatures>{{ __('Prepared by|Approved by|Received by') }}</x-slot:signatures>
</x-print.layout>
