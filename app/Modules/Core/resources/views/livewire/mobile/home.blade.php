<div class="space-y-3">
    @forelse ($cards as $card)
        <a href="{{ $card['url'] ?? '#' }}" class="block rounded-lg bg-surface p-4 ring-1 ring-line">
            <div class="flex items-baseline justify-between gap-2">
                <span class="text-sm text-muted">{{ $card['title'] }}</span>
                <span @class(['text-lg font-semibold tabular', 'text-danger' => $card['alert'] ?? false])>{{ $card['value'] }}</span>
            </div>
            @if ($card['detail'])<p class="mt-1 text-xs text-subtle">{{ $card['detail'] }}</p>@endif
            @if (count($card['rows'] ?? []) > 1)
                <dl class="mt-2 space-y-0.5 text-xs">@foreach ($card['rows'] as [$k, $v])<div class="flex justify-between"><dt class="text-subtle">{{ $k }}</dt><dd class="tabular">{{ $v }}</dd></div>@endforeach</dl>
            @endif
        </a>
    @empty
        <p class="text-sm text-subtle">{{ __('Nothing to show with your permissions.') }}</p>
    @endforelse
</div>
