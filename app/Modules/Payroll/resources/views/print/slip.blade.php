<x-print.layout :title="$title" :heading="__('Salary Slip')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ $line->employee->name }}</strong> ({{ $line->employee->code }})<br>{{ $line->employee->designation?->name }} @if ($line->employee->department) · {{ $line->employee->department->name }}@endif<br>{{ __(\App\Modules\People\Models\Employee::TYPES[$line->employee_type] ?? $line->employee_type) }}</td>
            <td><strong>{{ __('Month:') }}</strong> {{ $run->monthLabel() }}<br><strong>{{ __('Payroll:') }}</strong> {{ $run->number }}<br><strong>{{ __('Payroll policy') }}:</strong> {{ $line->policy['name'] ?? __('Company default') }}@if ($line->monthly_salary)<br><strong>{{ __('Monthly salary:') }}</strong> {{ \App\Support\Format::money($line->monthly_salary) }}@endif @if ($line->daily_rate)<br><strong>{{ __('Daily rate:') }}</strong> {{ \App\Support\Format::money($line->daily_rate) }} × {{ \App\Support\Format::qty($line->days_paid) }} {{ __('days') }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Line') }}</th><th class="num">{{ base_currency() }}</th></tr>
        @foreach ($line->items as $item)
            <tr><td>{{ \App\Modules\Payroll\Models\PayrollLineItem::KINDS[$item->kind] ?? $item->kind }}: {{ $item->description }}</td><td class="num">{{ \App\Support\Format::money($item->amount) }}</td></tr>
        @endforeach
        <tr class="totals"><td>{{ __('Net payable') }}</td><td class="num">{{ \App\Support\Format::money($line->net_payable) }}</td></tr>
        @if ((float) $line->carried_forward)<tr><td>{{ __('Carried to next month') }}</td><td class="num">{{ \App\Support\Format::money($line->carried_forward) }}</td></tr>@endif
        @if ($line->isPosted())<tr><td>{{ __('Paid so far') }}</td><td class="num">{{ \App\Support\Format::money($line->paid_amount) }}</td></tr>@endif
    </table>
    <x-slot:signatures>{{ __('Prepared by|Employee signature') }}</x-slot:signatures>
</x-print.layout>
