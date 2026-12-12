{{--
    Approve button for a draft document, aware of approval levels by amount (X3):
    <x-approve-button :document="$order" action="approve" always />
    "always" also shows it when the type needs no approval (orders are approved before they go out).
    Shows the level being given, why the user cannot give it, and the approvals so far.
--}}
@props(['document', 'action' => 'approveDocument', 'always' => false])

@php
    $user = auth()->user();
    $limits = app(\App\Support\Documents\ApprovalLimits::class);
    $needsApproval = app(\App\Support\Documents\Approvals::class)->required($document->documentType());
    $nextStep = $needsApproval && $document->isDraft() ? $limits->next($document) : null;
    $stepCount = $needsApproval && $document->isDraft() ? count($limits->steps($document)) : 0;
    $approvalTrail = $limits->history($document);
@endphp

@if ($always && ! $needsApproval && $document->isDraft() && $user->can($document->permissionKey().'.approve'))
    {{-- Orders are approved before they go out even when no second person is required. --}}
    <x-button variant="secondary" wire:click="{{ $action }}" wire:confirm="Approve {{ $document->number }}?">{{ __('Approve') }}</x-button>
@endif
@if ($document->isDraft() && $needsApproval && $nextStep && $user->can($limits->permissionFor($document)))
    @if (\App\Support\Documents\SeparationOfDuties::isCreator($document->getAttribute('created_by')))
        <span class="text-xs text-subtle" title="{{ __('The person who created a document cannot approve it.') }}">{{ __('Awaiting approval by another user') }}</span>
    @elseif ($refusal = $limits->refusal($document, $user))
        <span class="text-xs text-subtle">{{ $refusal }}</span>
    @else
        <x-button variant="secondary" wire:click="{{ $action }}" wire:confirm="Approve {{ $document->number }}?">{{ $stepCount > 1 ? __('Approve (level :level of :of)', ['level' => $nextStep['level'], 'of' => $stepCount]) : __('Approve') }}</x-button>
    @endif
@endif
@if ($approvalTrail->isNotEmpty() || $stepCount > 1)
    <div class="w-full text-xs text-subtle">
        @foreach ($approvalTrail as $a)
            <span @class(['me-3', 'line-through' => $a->voided_at])>{{ __('Level :level approved by :user, :date', ['level' => $a->level, 'user' => $a->user?->name ?? __('system'), 'date' => $a->approved_at->format('d-m-Y H:i')]) }}</span>@if ($a->voided_at)<span class="me-3">({{ $a->void_reason ?: __('voided') }})</span>@endif
        @endforeach
        @if ($nextStep && $stepCount > 1)
            <span>{{ __('Waiting: level :level of :of (:label)', ['level' => $nextStep['level'], 'of' => $stepCount, 'label' => $nextStep['label']]) }}</span>
        @endif
    </div>
@endif
