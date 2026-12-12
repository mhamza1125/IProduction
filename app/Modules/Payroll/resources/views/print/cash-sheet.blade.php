<x-print.layout :title="$title" :heading="__('Salaries Paid in Cash')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr><td><strong>{{ __('Payroll:') }}</strong> {{ $run->number }} · {{ $run->monthLabel() }}</td><td><strong>{{ __('Employees:') }}</strong> {{ $lines->count() }}</td></tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Employee') }}</th><th class="num">{{ base_currency() }}</th><th>{{ __('Signature / thumb') }}</th></tr>
        @foreach ($lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->employee->name }} ({{ $l->employee->code }})</td><td class="num">{{ \App\Support\Format::money(\App\Modules\Payroll\Services\BankTransfers::amountDue($l)) }}</td><td style="min-width:120px"></td></tr>
        @endforeach
        <tr class="totals"><td colspan="2">{{ __('Total') }}</td><td class="num">{{ \App\Support\Format::money($total) }}</td><td></td></tr>
    </table>
    <x-slot:signatures>{{ __('Paid by|Checked by') }}</x-slot:signatures>
</x-print.layout>
