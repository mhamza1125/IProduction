<x-print.layout :title="$title" :heading="__('Salary Transfer Advice')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%">{{ __('The Manager') }}<br>{{ $account?->bank_name ?? __('(your bank)') }}@if ($account?->branch)<br>{{ $account->branch }}@endif</td>
            <td><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($date) }}<br><strong>{{ __('Payroll:') }}</strong> {{ $run->number }} · {{ $run->monthLabel() }}</td>
        </tr></table>
    </x-slot:meta>
    <p>{{ __('Please debit our account :account with :currency :total and credit the :count accounts below with the amounts shown, as salaries for :month.', [
        'account' => $account ? ($account->account_title ? $account->account_title.', ' : '').($account->iban ?: $account->account_number) : '________________',
        'currency' => base_currency(), 'total' => \App\Support\Format::money($total), 'count' => $count, 'month' => $run->monthLabel()]) }}</p>
    @foreach ($groups as $bank => $lines)
        <h3>{{ $bank }}</h3>
        <table class="lines">
            <tr><th>#</th><th>{{ __('Employee') }}</th><th>{{ __('Account title') }}</th><th>{{ __('Account / IBAN') }}</th><th>{{ __('Branch') }}</th><th class="num">{{ base_currency() }}</th></tr>
            @foreach ($lines as $i => $l)
                <tr><td>{{ $i + 1 }}</td><td>{{ $l->employee->name }} ({{ $l->employee->code }})</td><td>{{ $l->employee->bank_account_title ?: $l->employee->name }}</td><td>{{ $l->employee->iban ?: $l->employee->bank_account_number }}</td><td>{{ $l->employee->bank_branch }}</td><td class="num">{{ \App\Support\Format::money(\App\Modules\Payroll\Services\BankTransfers::amountDue($l)) }}</td></tr>
            @endforeach
            <tr class="totals"><td colspan="5">{{ __('Total') }}</td><td class="num">{{ \App\Support\Format::money(\App\Support\Decimal::sum($lines->map(fn ($l) => \App\Modules\Payroll\Services\BankTransfers::amountDue($l)))) }}</td></tr>
        </table>
    @endforeach
    <p><strong>{{ __('Total to transfer') }}: {{ base_currency() }} {{ \App\Support\Format::money($total) }}</strong></p>
    <x-slot:signatures>{{ __('Authorised signatory|Authorised signatory') }}</x-slot:signatures>
</x-print.layout>
