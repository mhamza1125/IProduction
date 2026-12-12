<x-print.layout :title="$title" :heading="'Payroll sheet '.$run->monthLabel()" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr><td><strong>{{ __('Payroll:') }}</strong> {{ $run->number }} · {{ $run->department?->name ?? 'All departments' }}</td><td><strong>{{ __('Status:') }}</strong> {{ \Illuminate\Support\Str::headline($run->status) }}</td></tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Employee') }}</th><th class="num">{{ __('Salary / work') }}</th><th class="num">{{ __('OT + allow.') }}</th><th class="num">{{ __('Attendance') }}</th><th class="num">{{ __('Tax + contrib.') }}</th><th class="num">{{ __('Fines') }}</th><th class="num">{{ __('Loan') }}</th><th class="num">{{ __('Advance') }}</th><th class="num">{{ __('B/F') }}</th><th class="num">{{ __('Net') }}</th><th>{{ __('Signature') }}</th></tr>
        @foreach ($lines as $l)
            <tr><td>{{ $l->employee->name }} ({{ $l->employee->code }})</td><td class="num">{{ \App\Support\Format::money(\App\Support\Decimal::add($l->earnings, $l->arrears)) }}</td><td class="num">{{ \App\Support\Format::money(\App\Support\Decimal::add($l->overtime, $l->allowances)) }}</td>
                <td class="num">{{ \App\Support\Format::money($l->attendance_deduction) }}</td><td class="num">{{ \App\Support\Format::money(\App\Support\Decimal::add($l->income_tax, $l->employee_contributions)) }}</td><td class="num">{{ \App\Support\Format::money($l->fines) }}</td><td class="num">{{ \App\Support\Format::money($l->loan_installment) }}</td>
                <td class="num">{{ \App\Support\Format::money($l->advance_deduction) }}</td><td class="num">{{ \App\Support\Format::money($l->brought_forward) }}</td><td class="num"><strong>{{ \App\Support\Format::money($l->net_payable) }}</strong></td><td style="min-width:90px"></td></tr>
        @endforeach
        <tr class="totals"><td colspan="9">{{ __('Total net payable') }} ({{ base_currency() }})</td><td class="num">{{ \App\Support\Format::money($run->total_net) }}</td><td></td></tr>
    </table>
    <x-slot:signatures>{{ __('Prepared by (HR)|Checked by (Accounts)|Approved by') }}</x-slot:signatures>
</x-print.layout>
