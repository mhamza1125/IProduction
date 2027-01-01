{{-- Contractor pay sheet: approved piece work owed to one contractor, employee by employee. --}}
<x-print.layout :title="$title" :heading="__('Contractor Pay Sheet')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Paid to (contractor)') }}</strong><br>{{ $contractor->name }}@if ($contractor->code) ({{ $contractor->code }})@endif<br>{{ $contractor->phone }}</td>
            <td><strong>{{ __('Period:') }}</strong> {{ \App\Support\Format::date($from) }} – {{ \App\Support\Format::date($to) }}<br>
                <strong>{{ __('Total:') }}</strong> {{ base_currency() }} {{ \App\Support\Format::money($total) }}</td>
        </tr></table>
    </x-slot:meta>

    @forelse ($groups as $group)
        <h3>{{ $group['name'] }}@if ($group['code']) <span style="font-weight:normal">({{ $group['code'] }})</span>@endif</h3>
        <table class="lines">
            <tr><th>{{ __('Date') }}</th><th>{{ __('PTC') }}</th><th>{{ __('Item') }}</th><th>{{ __('Stage / work') }}</th><th class="num">{{ __('Pieces') }}</th>
                <th class="num">{{ __('Rate') }}</th><th class="num">{{ __('Commission') }}</th><th class="num">{{ __('Amount') }} ({{ base_currency() }})</th></tr>
            @foreach ($group['rows'] as $w)
                <tr><td>{{ \App\Support\Format::date($w->work_date) }}</td><td>{{ $w->ptc?->number }}</td><td>{{ $w->ptc?->variant?->fullLabel() }}</td>
                    <td>{{ $w->stage?->name ?? $w->description }}</td>
                    <td class="num">{{ \App\Support\Format::qty(\App\Support\Decimal::add((string) $w->quantity, (string) $w->paid_rejected_qty, 4)) }}</td>
                    <td class="num">{{ \App\Support\Format::money($w->rate, null, 4) }}</td>
                    <td class="num">{{ $w->commission_rate === null ? '' : \App\Support\Format::money($w->commission_rate, null, 4) }}</td>
                    <td class="num">{{ \App\Support\Format::money($w->amount) }}</td></tr>
            @endforeach
            <tr><td colspan="4"><strong>{{ __('Subtotal') }}</strong></td><td class="num"><strong>{{ \App\Support\Format::qty($group['pieces']) }}</strong></td><td></td><td></td>
                <td class="num"><strong>{{ \App\Support\Format::money($group['amount']) }}</strong></td></tr>
        </table>
    @empty
        <p>{{ __('No approved piece work for this contractor in this period.') }}</p>
    @endforelse

    @if ($groups->isNotEmpty())
        <p style="text-align:right; font-size:13px"><strong>{{ __('Total payable to :name', ['name' => $contractor->name]) }}: {{ base_currency() }} {{ \App\Support\Format::money($total) }}</strong></p>
    @endif
    @if ($pending > 0)
        <p>{{ trans_choice(':count piece work entry in this period is still waiting for approval and is not included.|:count piece work entries in this period are still waiting for approval and are not included.', $pending, ['count' => $pending]) }}</p>
    @endif
    <p style="font-size:11px">{{ __('Amounts are what was posted to the contractor payable when each entry was approved. Payments are made to the contractor, who pays the team.') }}</p>
    <x-slot:signatures>{{ __('Prepared by|Approved by|Received by (contractor)') }}</x-slot:signatures>
</x-print.layout>
