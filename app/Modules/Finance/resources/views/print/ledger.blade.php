<x-print.layout :title="$title" :heading="__('Ledger')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta">
            <tr><td><strong>{{ $typeLabel }}:</strong> {{ \App\Modules\Finance\Services\LedgerSubjects::label($subject) }}</td>
                <td style="text-align:right"><strong>{{ __('Period:') }}</strong> {{ $from ? \App\Support\Format::date($from) : 'Start' }} {{ __('to') }} {{ $to ? \App\Support\Format::date($to) : 'Today' }}</td></tr>
            <tr><td><strong>{{ __('Currency:') }}</strong> {{ $currency }}</td><td></td></tr>
        </table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Date') }}</th><th>{{ __('Document') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th><th class="num">{{ __('Balance') }}</th></tr>
        <tr><td colspan="5"><strong>{{ __('Opening balance') }}</strong></td><td class="num">{{ \App\Support\Format::money($ledger['opening']) }}</td></tr>
        @foreach ($ledger['rows'] as $row)
            <tr>
                <td>{{ \App\Support\Format::date($row['line']->line_date) }}</td>
                <td>{{ \App\Support\Documents\Reference::number($row['line']->journal->source) ?? $row['line']->journal->number }}</td>
                <td>{{ $row['line']->memo ?? $row['line']->journal->description }}</td>
                <td class="num">{{ (float) $row['line']->debit ? \App\Support\Format::money($row['line']->debit) : '' }}</td>
                <td class="num">{{ (float) $row['line']->credit ? \App\Support\Format::money($row['line']->credit) : '' }}</td>
                <td class="num">{{ \App\Support\Format::money($row['balance']) }}</td>
            </tr>
        @endforeach
        <tr class="totals"><td colspan="3">{{ __('Closing balance') }}</td><td class="num">{{ \App\Support\Format::money($ledger['debits']) }}</td><td class="num">{{ \App\Support\Format::money($ledger['credits']) }}</td><td class="num">{{ \App\Support\Format::money($ledger['closing']) }}</td></tr>
    </table>
</x-print.layout>
