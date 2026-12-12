<x-print.layout :title="$title" :heading="__('Contractor Job')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Contractor') }}</strong><br>{{ $job->contractor->name }}<br>{{ $job->contractor->phone }}<br>{!! nl2br(e((string) $job->contractor->address)) !!}</td>
            <td><strong>{{ __('Job No:') }}</strong> {{ $job->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($job->job_date) }}<br><strong>{{ __('Due:') }}</strong> {{ \App\Support\Format::date($job->due_date) }}@if ($job->orderLine)<br><strong>{{ __('Order:') }}</strong> {{ $job->orderLine->order->number }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>#</th><th>{{ __('Output') }}</th><th>{{ __('Stage') }}</th><th class="num">{{ __('Agreed') }}</th>@can('cost.view')<th class="num">{{ __('Rate') }} ({{ base_currency() }})</th>@endcan<th class="num">{{ __('Received') }}</th><th class="num">{{ __('Accepted') }}</th><th class="num">{{ __('Rejected') }}</th></tr>
        @foreach ($job->lines as $i => $l)
            <tr><td>{{ $i + 1 }}</td><td>{{ $l->variant->fullLabel() }}</td><td>{{ $l->stage?->name ?? 'Finished' }}</td><td class="num">{{ \App\Support\Format::qty($l->quantity) }}</td>
                @can('cost.view')<td class="num">{{ \App\Support\Format::money($l->rate, null, 4) }}</td>@endcan<td class="num">{{ \App\Support\Format::qty($l->received_qty) }}</td><td class="num">{{ \App\Support\Format::qty($l->accepted_qty) }}</td><td class="num">{{ \App\Support\Format::qty($l->rejected_qty) }}</td></tr>
        @endforeach
    </table>
    @if ($reconciliation->isNotEmpty())
        <h3>{{ __('Material') }}</h3>
        <table class="lines">
            <tr><th>{{ __('Material') }}</th><th class="num">{{ __('Expected') }}</th><th class="num">{{ __('Issued') }}</th><th class="num">{{ __('Used') }}</th><th class="num">{{ __('Returned') }}</th><th class="num">{{ __('Wastage') }}</th><th class="num">{{ __('Held') }}</th></tr>
            @foreach ($reconciliation as $r)
                <tr><td>{{ $r['variant']->fullLabel() }}</td><td class="num">{{ \App\Support\Format::qty($r['expected']) }}</td><td class="num">{{ \App\Support\Format::qty($r['issued']) }}</td><td class="num">{{ \App\Support\Format::qty($r['consumed']) }}</td>
                    <td class="num">{{ \App\Support\Format::qty($r['returned']) }}</td><td class="num">{{ \App\Support\Format::qty($r['wastage']) }}</td><td class="num">{{ \App\Support\Format::qty($r['held']) }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($job->notes)<p><strong>{{ __('Notes:') }}</strong> {{ $job->notes }}</p>@endif
    <x-slot:signatures>{{ __('Issued by|Contractor|Received by') }}</x-slot:signatures>
</x-print.layout>
