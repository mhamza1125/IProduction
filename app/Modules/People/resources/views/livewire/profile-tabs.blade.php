<div class="space-y-4">
    @if ($roles !== [])
        <x-card :title="__('Same business')">
            <ul class="space-y-1 text-sm">
                @foreach ($roles as $r)
                    <li><span class="text-subtle">{{ __($r['label']) }}:</span>
                        @if ($r['url'])<a href="{{ $r['url'] }}" wire:navigate class="text-link hover:underline">{{ $r['name'] }}</a>@else{{ $r['name'] }}@endif
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <x-card :padding="false">
        <div class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2">
            <nav class="flex flex-1 flex-wrap gap-1 text-sm" aria-label="{{ __('Profile history') }}">
                <button type="button" wire:click="$set('tab', 'overview')" @class(['rounded-md px-2.5 py-1', 'bg-selected text-selected-fg font-medium' => $tab === 'overview', 'text-muted hover:bg-hover' => $tab !== 'overview'])>{{ __('Overview') }}</button>
                <button type="button" wire:click="$set('tab', 'activity')" @class(['rounded-md px-2.5 py-1', 'bg-selected text-selected-fg font-medium' => $tab === 'activity', 'text-muted hover:bg-hover' => $tab !== 'activity'])>{{ __('Activity') }}</button>
                @foreach ($sections as $s)
                    <button type="button" wire:click="$set('tab', '{{ $s->key }}')" @class(['rounded-md px-2.5 py-1', 'bg-selected text-selected-fg font-medium' => $tab === $s->key, 'text-muted hover:bg-hover' => $tab !== $s->key])>{{ __($s->label) }}</button>
                @endforeach
            </nav>
            <select wire:model.live="period" aria-label="{{ __('Period') }}" class="rounded-md border-0 bg-surface py-1.5 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                @foreach (\App\Modules\People\Livewire\ProfileTabs::PERIODS as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach
            </select>
        </div>

        @if ($tab === 'overview')
            <div class="grid gap-4 p-4 md:grid-cols-2">
                @forelse ($overview as $o)
                    <div class="rounded-md ring-1 ring-line" wire:key="ov-{{ $o['key'] }}">
                        <button type="button" wire:click="$set('tab', '{{ $o['key'] }}')" class="flex w-full items-baseline justify-between gap-2 border-b border-line px-3 py-2 text-start hover:bg-hover">
                            <span class="font-medium">{{ __($o['label']) }}</span>
                            <span class="text-sm text-muted">{{ $o['count'] }}@if ($o['totals'] !== []) · {{ implode(' · ', $o['totals']) }}@endif</span>
                        </button>
                        <ul class="divide-y divide-line text-sm">
                            @foreach ($o['latest'] as $r)
                                <li class="flex items-baseline justify-between gap-2 px-3 py-1.5">
                                    <span class="min-w-0 truncate">
                                        <span class="text-xs text-subtle">@date($r['date'])</span>
                                        @if ($r['url'])<a href="{{ $r['url'] }}" wire:navigate class="text-link hover:underline">{{ $r['title'] }}</a>@else{{ $r['title'] }}@endif
                                    </span>
                                    <span class="shrink-0 tabular text-muted">{{ $r['amount'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-sm text-subtle md:col-span-2">{{ __('No records in this period that you have access to.') }}</p>
                @endforelse
            </div>
        @else
            <x-table :empty="__('No records in this period.')">
                <x-slot:head>
                    <x-table.th>{{ __('Date') }}</x-table.th>
                    @if ($tab === 'activity')<x-table.th>{{ __('Type') }}</x-table.th>@endif
                    <x-table.th>{{ __('Record') }}</x-table.th><x-table.th>{{ __('Details') }}</x-table.th><x-table.th>{{ __('Status') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th>
                </x-slot:head>
                @foreach ($rows as $r)
                    <tr wire:key="row-{{ $r['key'] }}">
                        <x-table.td>@date($r['date'])</x-table.td>
                        @if ($tab === 'activity')<x-table.td class="text-xs text-muted">{{ __($r['section']) }}</x-table.td>@endif
                        <x-table.td>@if ($r['url'])<a href="{{ $r['url'] }}" wire:navigate class="text-link hover:underline">{{ $r['title'] }}</a>@else{{ $r['title'] }}@endif</x-table.td>
                        <x-table.td class="text-xs text-muted">{{ $r['detail'] }}</x-table.td>
                        <x-table.td>@if ($r['status'])<x-status :status="$r['status']" />@endif</x-table.td>
                        <x-table.td align="right" class="tabular">{{ $r['amount'] }}</x-table.td>
                    </tr>
                @endforeach
            </x-table>
            @if ($more)
                <div class="border-t border-line px-4 py-2 text-center"><button type="button" wire:click="showMore" class="text-sm text-link hover:underline">{{ __('Show more') }}</button></div>
            @endif
        @endif
    </x-card>
</div>
