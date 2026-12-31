{{-- Hand-over slip for one Stage Issue: travels with the pieces, comes back with the counts. --}}
<x-print.layout :title="$title" :heading="__('Hand-over Slip')" :for-pdf="$forPdf">
    <x-slot:meta>
        <table class="meta"><tr>
            <td style="width:55%"><strong>{{ __('Issued to') }}</strong><br>{{ $t->workerName() }}<br>
                <strong>{{ __('Stage:') }}</strong> {{ $t->ptcStage?->stage->name }}@if ($next)<br><strong>{{ __('Next stage:') }}</strong> {{ $next->stage->name }}@endif</td>
            <td><strong>{{ __('PTC:') }}</strong> {{ $ptc->number }}<br><strong>{{ __('Date:') }}</strong> {{ \App\Support\Format::date($t->transaction_date) }}
                @if ($ptc->orderLine)<br><strong>{{ __('Order:') }}</strong> {{ $ptc->orderLine->order->number }} · {{ $ptc->orderLine->order->customer->name }}@endif</td>
        </tr></table>
    </x-slot:meta>
    <table class="lines">
        <tr><th>{{ __('Item') }}</th><th class="num">{{ __('Issued') }}</th><th class="num">{{ __('Good returned') }}</th><th class="num">{{ __('Rejected') }}</th><th>{{ __('Reason for rejects') }}</th></tr>
        <tr><td>{{ $t->variant->fullLabel() }}</td><td class="num"><strong>{{ \App\Support\Format::qty($t->quantity) }}</strong> {{ $t->variant->item->stockUnit->symbol ?? '' }}</td>
            <td style="height:36px"></td><td></td><td></td></tr>
    </table>
    <p>{{ __('Return date:') }} ____________________ &nbsp; {{ __('Received back by:') }} ____________________</p>
    <p style="font-size:11px">{{ __('Only good pieces are paid. Rejected pieces are fixed or remade and paid when they come back good.') }}</p>
    <x-slot:signatures>{{ __('Issued by|Worker|Received back by') }}</x-slot:signatures>
</x-print.layout>
