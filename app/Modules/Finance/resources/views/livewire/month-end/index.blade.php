<div class="space-y-6">
    <x-page-header :title="__('Month-end close')" :description="__('Work through the checklist, count and close the cash, close the year when it ends, then lock the period so nothing more is posted into it.')">
        <input type="month" wire:model.live="month" aria-label="{{ __('Month') }}" class="rounded-md border-0 bg-surface py-2 px-3 text-sm ring-1 ring-inset ring-line-strong">
    </x-page-header>

    <x-card :title="__('Checklist for :month', ['month' => $start->translatedFormat('F Y')])" :padding="false">
        <ul class="divide-y divide-line">
            @foreach ($checklist as $item)
                <li wire:key="c-{{ $item['key'] }}" class="flex items-start gap-3 px-4 py-3">
                    <x-icon :name="$item['ok'] ? 'check' : 'exclamation'" @class(['mt-0.5 size-5 shrink-0', 'text-success' => $item['ok'], 'text-warning' => ! $item['ok']]) />
                    <div class="flex-1">
                        <div class="text-sm font-medium text-fg">{{ $item['label'] }}</div>
                        <div class="text-xs text-muted">{{ $item['detail'] }}</div>
                    </div>
                    @if ($item['url'] && ! $item['ok']) <a href="{{ $item['url'] }}" wire:navigate class="text-sm text-link hover:underline">{{ __('Open') }}</a> @endif
                </li>
            @endforeach
        </ul>
    </x-card>

    <x-card :title="__('Cash count')" :padding="false">
        <x-table :empty="__('No cash accounts.')">
            <x-slot:head>
                <x-table.th>{{ __('Cash account') }}</x-table.th><x-table.th align="right">{{ __('Book balance at month end') }}</x-table.th>
                <x-table.th align="right">{{ __('Counted') }}</x-table.th><x-table.th align="right">{{ __('Over / short') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th><x-table.th></x-table.th>
            </x-slot:head>
            @foreach ($cash as $row)
                @php($c = $row['closing'])
                <tr wire:key="cash-{{ $row['account']->id }}">
                    <x-table.td class="font-medium">{{ $row['account']->name }}</x-table.td>
                    <x-table.td align="right">@money($row['book'], $row['account']->currency_code)</x-table.td>
                    <x-table.td align="right">
                        @if ($c?->status === 'closed')
                            @money($c->counted, $row['account']->currency_code)
                        @else
                            <x-input type="number" step="0.01" min="0" wire:model="counted.{{ $row['account']->id }}" :placeholder="$c ? (string) $c->counted : ''" aria-label="{{ __('Counted') }}" class="w-36" />
                        @endif
                    </x-table.td>
                    <x-table.td align="right">@if ($c) @money($c->difference, $row['account']->currency_code) @endif</x-table.td>
                    <x-table.td>@if ($c) <x-status :status="$c->status" /> @else <span class="text-subtle">{{ __('Not counted') }}</span> @endif</x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @if ($c?->status !== 'closed')
                            @can('month_end.post') <x-button size="sm" variant="secondary" wire:click="countCash({{ $row['account']->id }})">{{ __('Save count') }}</x-button> @endcan
                        @endif
                        @if ($c?->status === 'counted')
                            @can('month_end.approve') <x-button size="sm" wire:click="closeCash({{ $c->id }})" wire:confirm="{{ __('Close the cash book? Any difference is posted to Cash Over and Short.') }}">{{ __('Close') }}</x-button> @endcan
                        @endif
                        @if ($c?->status === 'closed')
                            @can('month_end.override') <x-button size="sm" variant="ghost" wire:click="reopenCash({{ $c->id }})">{{ __('Reopen (needs a reason)') }}</x-button> @endcan
                        @endif
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        <p class="border-t border-line px-4 py-3 text-xs text-muted">{{ __('The person who counts cannot close the count. Once closed, nothing can be dated in that month on the cash account; the next month starts from the closing balance.') }}</p>
    </x-card>

    <x-card :title="__('Year-end close :year', ['year' => $yearLabel])">
        <p class="text-sm text-muted">{{ __('Moves the year\'s income and expenses to Retained Earnings on :date. The profit and loss of the year still shows its figures. Run it again after late postings; reverse it if needed.', ['date' => \App\Support\Format::date($yearEnd)]) }}</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            @if ($yearClosing) <x-status :status="$yearClosing->status" /> @endif
            @can('month_end.post')
                <x-button size="sm" wire:click="closeYear" wire:confirm="{{ __('Close the fiscal year to Retained Earnings?') }}">{{ $yearClosing?->status === 'closed' ? __('Close what is left') : __('Close the year') }}</x-button>
            @endcan
            @if ($yearClosing?->status === 'closed')
                @can('month_end.override') <x-button size="sm" variant="ghost" wire:click="reverseYear({{ $yearClosing->id }})">{{ __('Reverse (needs a reason)') }}</x-button> @endcan
            @endif
        </div>
    </x-card>

    <x-card :title="__('Lock the period')">
        <p class="text-sm text-muted">{{ __('Locked up to: :date', ['date' => $lockDate ? \App\Support\Format::date($lockDate) : __('nothing locked')]) }}</p>
        <div class="mt-3 flex flex-wrap items-end gap-2">
            <x-input :label="__('Reason (for reopening, reversing or locking)')" wire:model="reason" class="min-w-72 flex-1" />
            @can('period_lock.edit')
                <x-button wire:click="lockPeriod" wire:confirm="{{ __('Lock everything up to the end of :month?', ['month' => $start->translatedFormat('F Y')]) }}">{{ __('Lock up to :date', ['date' => \App\Support\Format::date($start->endOfMonth())]) }}</x-button>
            @endcan
        </div>
    </x-card>
</div>
