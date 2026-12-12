<x-print.layout :title="$title" :heading="__('Final Settlement')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ $settlement->employee->name }}</strong> ({{ $settlement->employee->code }})<br>{{ $settlement->employee->designation?->name }}@if ($settlement->employee->department) · {{ $settlement->employee->department->name }}@endif<br>{{ __('Joined') }} {{ \App\Support\Format::date($settlement->employee->join_date) }} · {{ __('Left') }} {{ \App\Support\Format::date($settlement->exit_date) }}</td>
            <td><strong>{{ __('Settlement:') }}</strong> {{ $settlement->number }}<br><strong>{{ __('Reason:') }}</strong> {{ __(\App\Modules\Payroll\Models\FinalSettlement::REASONS[$settlement->exit_reason] ?? $settlement->exit_reason) }}<br><strong>{{ __('Years of service:') }}</strong> {{ \App\Support\Format::qty($settlement->service_years) }}</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Line') }}</th><th class="num">{{ base_currency() }}</th></tr>
        @foreach ($settlement->lines as $l)
            <tr><td>{{ __(\App\Modules\Payroll\Models\FinalSettlement::KINDS[$l['kind']] ?? $l['kind']) }}: {{ $l['description'] }}</td><td class="num">{{ \App\Support\Format::money($l['amount']) }}</td></tr>
        @endforeach
        <tr class="totals"><td>{{ \App\Support\Decimal::isNegative($settlement->net_payable) ? __('The employee owes') : __('Net payable') }}</td><td class="num">{{ \App\Support\Format::money($settlement->net_payable) }}</td></tr>
        @if ($settlement->isPosted())<tr><td>{{ __('Paid so far') }}</td><td class="num">{{ \App\Support\Format::money($settlement->paid_amount) }}</td></tr>@endif
    </table>
    @if ($settlement->notes)<p>{{ $settlement->notes }}</p>@endif
    <x-slot:signatures>{{ __('Prepared by (HR)|Approved by|Received by the employee') }}</x-slot:signatures>
</x-print.layout>
