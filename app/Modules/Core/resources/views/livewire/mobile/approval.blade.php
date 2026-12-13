<div class="space-y-4">
    <div class="rounded-lg bg-surface p-4 ring-1 ring-line">
        <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono font-semibold">{{ $doc->getAttribute('number') }}</span>
            <x-status :status="$doc->getAttribute('status')" />
        </div>
        <div class="text-xs text-subtle">{{ __($label) }} · {{ $s['date'] }}</div>
        @if ($s['party'])<div class="mt-2 text-sm">{{ $s['party'] }}</div>@endif
        @if ($s['amount'])<div class="mt-1 text-2xl font-semibold tabular">{{ $s['amount'] }}</div>@endif
        <dl class="mt-2 space-y-1 text-sm">
            @foreach ($s['figures'] as $k => $v)<div><dt class="text-xs text-subtle">{{ __($k) }}</dt><dd>{{ $v }}</dd></div>@endforeach
        </dl>
    </div>

    @if ($s['lines'] !== [])
        <div class="rounded-lg bg-surface p-4 ring-1 ring-line">
            <p class="mb-2 text-xs font-medium uppercase text-subtle">{{ __('Lines') }}</p>
            <ul class="divide-y divide-line text-sm">
                @foreach ($s['lines'] as [$name, $figure])<li class="flex justify-between gap-2 py-1.5"><span>{{ $name }}</span><span class="tabular text-muted">{{ $figure }}</span></li>@endforeach
            </ul>
            @if ($s['more'] > 0)<p class="mt-1 text-xs text-subtle">{{ __('and :n more', ['n' => $s['more']]) }}</p>@endif
        </div>
    @endif

    @if ($s['attachments'] !== [])
        <div class="rounded-lg bg-surface p-4 ring-1 ring-line">
            <p class="mb-2 text-xs font-medium uppercase text-subtle">{{ __('Attachments') }}</p>
            @foreach ($s['attachments'] as $a)<a href="{{ $a['url'] }}" class="block py-1 text-sm text-link">{{ $a['name'] }}</a>@endforeach
        </div>
    @endif

    @if ($trail->isNotEmpty() || $steps > 1)
        <div class="text-xs text-subtle">
            @foreach ($trail as $t)<div @class(['line-through' => $t->voided_at])>{{ __('Level :level approved by :user, :date', ['level' => $t->level, 'user' => $t->user?->name ?? __('system'), 'date' => $t->approved_at->format('d-m-Y H:i')]) }}</div>@endforeach
            @if ($next && $steps > 1)<div>{{ __('Waiting: level :level of :of (:label)', ['level' => $next['level'], 'of' => $steps, 'label' => $next['label']]) }}</div>@endif
        </div>
    @endif

    @if ($canAct)
        @if ($refusal)
            <p class="text-sm text-subtle">{{ $refusal }}</p>
        @else
            <div class="space-y-2 rounded-lg bg-surface p-4 ring-1 ring-line">
                <x-button class="w-full justify-center" wire:click="approve" wire:confirm="{{ __('Approve :number?', ['number' => $doc->getAttribute('number')]) }}">{{ $steps > 1 && $next ? __('Approve (level :level of :of)', ['level' => $next['level'], 'of' => $steps]) : __('Approve') }}</x-button>
                <form wire:submit="reject" class="space-y-2">
<x-form-errors />
                    <x-input :label="__('Reason to reject')" wire:model="reason" />
                    <x-button type="submit" variant="danger" class="w-full justify-center">{{ __('Reject') }}</x-button>
                </form>
            </div>
        @endif
    @elseif ($doc->getAttribute('status') === 'draft' && \App\Support\Documents\SeparationOfDuties::isCreator($doc->getAttribute('created_by')))
        <p class="text-sm text-subtle">{{ __('You created this document, so another user must approve it.') }}</p>
    @endif
    @if ($desktop)<a href="{{ $desktop }}" class="block text-center text-xs text-link">{{ __('Open on the full site') }}</a>@endif
</div>
