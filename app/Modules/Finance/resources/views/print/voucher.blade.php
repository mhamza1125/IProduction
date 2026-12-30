@php
    $first = $journals->first();
    $source = $first?->source;
    // Not every source has a number (a cash count, a year-end close has its own label).
    $sourceNumber = $source !== null && (array_key_exists('number', $source->getAttributes()) || $source->hasGetMutator('number')) ? $source->getAttribute('number') : null;
    $parties = $journals->flatMap->lines->map(fn ($l) => $l->ledgerable?->getAttribute('name'))->filter()->unique()->implode(', ');
    $isReceipt = in_array($journal->voucher_type, ['CRV', 'BRV'], true);
    $isPayment = in_array($journal->voucher_type, ['CPV', 'BPV'], true);
@endphp
<x-print.layout :title="$title" :heading="__($journal->voucherLabel())" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%">
                @if ($parties !== '')
                    <strong>{{ $isReceipt ? __('Received from') : ($isPayment ? __('Paid to') : __('Party')) }}</strong><br>{{ $parties }}<br>
                @endif
                <strong>{{ __('Narration') }}</strong><br>{{ $first?->description }}
            </td>
            <td>
                <strong>{{ __('Voucher No:') }}</strong> {{ $journal->voucher_number }}<br>
                <strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($journal->journal_date) }}<br>
                @if ($sourceNumber && $sourceNumber !== $journal->voucher_number)
                    <strong>{{ __('Document:') }}</strong> {{ $sourceNumber }}<br>
                @endif
                <strong>{{ __('Journal:') }}</strong> {{ $journals->pluck('number')->implode(', ') }}
            </td>
        </tr></table>
    </x-slot:meta>

    @foreach ($journals as $j)
        <table class="lines">
            <tr><th>{{ __('Account') }}</th><th>{{ __('Party') }}</th><th>{{ __('Memo') }}</th><th class="num">{{ __('Debit') }} ({{ $j->currency_code }})</th><th class="num">{{ __('Credit') }} ({{ $j->currency_code }})</th></tr>
            @foreach ($j->lines as $l)
                <tr>
                    <td>{{ $l->moneyAccount?->name ?? ($l->account?->code.' '.$l->account?->name) }}</td>
                    <td>{{ $l->ledgerable?->getAttribute('name') }}</td>
                    <td>{{ $l->memo }}</td>
                    <td class="num">{{ \App\Support\Decimal::isZero($l->debit) ? '' : \App\Support\Format::money($l->debit) }}</td>
                    <td class="num">{{ \App\Support\Decimal::isZero($l->credit) ? '' : \App\Support\Format::money($l->credit) }}</td>
                </tr>
            @endforeach
            @php($total = \App\Support\Decimal::sum($j->lines->pluck('debit')->map(fn ($d) => (string) $d)->all()))
            <tr class="totals"><td colspan="3">{{ __('Total') }}</td><td class="num">{{ \App\Support\Format::money($total) }}</td><td class="num">{{ \App\Support\Format::money($total) }}</td></tr>
        </table>
        <p><strong>{{ __('Amount in words:') }}</strong> {{ \App\Support\AmountInWords::format($total, $j->currency_code) }}</p>
    @endforeach

    @if ($preparedBy)
        <p>{{ __('Prepared by') }}: {{ $preparedBy }}</p>
    @endif
    <x-slot:signatures>{{ $isPayment ? __('Prepared by|Checked by|Approved by|Received by') : ($isReceipt ? __('Prepared by|Checked by|Approved by|Cashier') : __('Prepared by|Checked by|Approved by')) }}</x-slot:signatures>
</x-print.layout>
