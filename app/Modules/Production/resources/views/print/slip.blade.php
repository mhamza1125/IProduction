{{-- Slip for one PTC transaction. A Stage Issue travels with the pieces and comes back with the counts. --}}
@php
    $issue = $t->type === 'stage_issue';
    $material = in_array($t->type, ['material_issue', 'extra_issue', 'return_to_store', 'wastage', 'consume'], true);
    $heading = $issue ? __('Hand-over Slip') : __(':type Slip', ['type' => __($t->label())]);
    $unit = $t->variant->item->stockUnit->symbol ?? '';
@endphp
<x-print.layout :title="$title" :heading="$heading" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%">
                @if ($t->workerName())<strong>{{ $issue || $material ? __('Issued to') : __('Worker') }}</strong><br>{{ $t->workerName() }}<br>@endif
                @if ($t->ptcStage)<strong>{{ __('Stage:') }}</strong> {{ $t->ptcStage->stage->name }}@endif
                @if ($issue && $next)<br><strong>{{ __('Next stage:') }}</strong> {{ $next->stage->name }}@endif
            </td>
            <td><strong>{{ __('PTC:') }}</strong> {{ $ptc->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($t->transaction_date) }}
                <br><strong>{{ __('Transaction:') }}</strong> {{ __($t->label()) }}
                @if ($ptc->orderLine)<br><strong>{{ __('Order:') }}</strong> {{ $ptc->orderLine->order->number }} · {{ $ptc->orderLine->order->customer->name }}@endif</td>
        </tr></table>
    </x-slot:meta>
    @if ($issue)
        <table class="lines">
            <tr><th>{{ __('Item') }}</th><th class="num">{{ __('Issued') }}</th><th class="num">{{ __('Good returned') }}</th><th class="num">{{ __('Rejected') }}</th><th>{{ __('Reason for rejects') }}</th></tr>
            <tr><td>{{ $t->variant->fullLabel() }}</td><td class="num"><strong>{{ \App\Support\Format::qty($t->quantity) }}</strong> {{ $unit }}</td>
                <td style="height:36px"></td><td></td><td></td></tr>
        </table>
        <p>{{ __('Return date:') }} ____________________ &nbsp; {{ __('Received back by:') }} ____________________</p>
        <p style="font-size:11px">{{ __('Only good pieces are paid. Rejected pieces are fixed or remade and paid when they come back good.') }}</p>
    @else
        <table class="lines">
            <tr><th>{{ $material ? __('Material') : __('Item') }}</th><th>{{ __('Lot') }}</th><th class="num">{{ __('Quantity') }}</th><th>{{ __('Reason / note') }}</th></tr>
            <tr><td>{{ $t->variant->fullLabel() }}</td><td>{{ $t->lot?->lot_number }}</td>
                <td class="num"><strong>{{ \App\Support\Format::qty($t->quantity) }}</strong> {{ $unit }}</td><td>{{ $t->reason }}</td></tr>
        </table>
        <p style="font-size:11px">{{ __('Recorded by :name.', ['name' => $t->creator?->name ?? '—']) }}</p>
    @endif
    <x-slot:signatures>{{ $issue || $material ? __('Issued by|Worker|Received back by') : __('Recorded by|Worker|Checked by') }}</x-slot:signatures>
</x-print.layout>
