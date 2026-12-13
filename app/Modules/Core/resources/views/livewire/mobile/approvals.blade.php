<div class="space-y-2">
    @forelse ($docs as $d)
        <a href="{{ route('mobile.approval', ['type' => $d['type'], 'id' => $d['id']]) }}" wire:navigate class="block rounded-lg bg-surface p-3 ring-1 ring-line">
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-mono text-sm">{{ $d['number'] }}</span>
                @if ($d['amount'])<span class="text-sm font-semibold tabular">{{ $d['amount'] }}</span>@endif
            </div>
            <div class="text-xs text-subtle">{{ __($d['label']) }} · {{ $d['date'] }}</div>
        </a>
    @empty
        <p class="text-sm text-subtle">{{ __('Nothing is waiting for your approval.') }}</p>
    @endforelse
    @foreach ($queues as $q)
        <a href="{{ $q['url'] }}" class="block rounded-lg bg-surface p-3 text-sm ring-1 ring-line">{{ $q['label'] }} <span class="float-end font-semibold">{{ $q['count'] }}</span></a>
    @endforeach
</div>
