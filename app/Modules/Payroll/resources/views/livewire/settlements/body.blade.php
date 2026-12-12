<x-card :title="__('Settlement')" :padding="false">
    <x-table>
        <x-slot:head><x-table.th>{{ __('Line') }}</x-table.th><x-table.th align="right">{{ base_currency() }}</x-table.th></x-slot:head>
        @foreach ($lines as $i => $l)
            <tr wire:key="sl-{{ $i }}"><x-table.td>{{ __(\App\Modules\Payroll\Models\FinalSettlement::KINDS[$l['kind']] ?? $l['kind']) }}: {{ $l['description'] }}</x-table.td><x-table.td align="right">@money($l['amount'])</x-table.td></tr>
        @endforeach
        <tr><x-table.td>{{ __('Total to pay') }}</x-table.td><x-table.td align="right">@money($doc->total_pay)</x-table.td></tr>
        <tr><x-table.td>{{ __('Total to recover') }}</x-table.td><x-table.td align="right">−@money($doc->total_recover)</x-table.td></tr>
        <tr class="font-semibold"><x-table.td>{{ \App\Support\Decimal::isNegative($doc->net_payable) ? __('The employee owes') : __('Net payable') }}</x-table.td><x-table.td align="right">@money($doc->net_payable)</x-table.td></tr>
    </x-table>
</x-card>
