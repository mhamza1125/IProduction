{{--
    Workflow buttons for a document using HandlesDocumentActions:
    <x-document-actions :document="$adjustment" :edit-route="..." :print-route="..." />
    Buttons appear only when the status allows them and the user has the permission.
    Actions that need a reason open a small form first.
--}}
@props(['document', 'editRoute' => null, 'printRoute' => null])

@php
    $key = $document->permissionKey();
    $user = auth()->user();
    $locked = app(\App\Support\Documents\PeriodLock::class)->isLocked($document->documentDate());
    $needsApproval = app(\App\Support\Documents\Approvals::class)->required($document->documentType());
    $canPost = ! $document->isPosted() && ($document->isApproved() || (! $needsApproval && $document->isDraft()));
@endphp

<div x-data="{ ask: null }" class="flex flex-wrap items-center gap-2">
    <x-status :status="$document->status" />

    @if ($document->isDraft() && $editRoute && $user->can("$key.edit"))
        <x-button variant="secondary" :href="$editRoute" icon="pencil">{{ __('Edit') }}</x-button>
    @endif
    <x-approve-button :document="$document" />
    @if ($document->isApproved() && ! $document->isPosted() && $user->can("$key.approve"))
        <x-button variant="ghost" x-on:click="ask = 'draft'">{{ __('Return to draft') }}</x-button>
    @endif
    @if ($canPost && $user->can("$key.post"))
        @if ($locked)
            <x-button x-on:click="ask = 'post'">{{ __('Post (locked period') }})</x-button>
        @else
            <x-button wire:click="postDocumentAction" wire:confirm="Post {{ $document->number }}? Posting changes stock and accounts and cannot be undone except by a reversal.">{{ __('Post') }}</x-button>
        @endif
    @endif
    @if (! $document->isPosted() && ! $document->isCancelled() && $user->can("$key.cancel"))
        <x-button variant="ghost" x-on:click="ask = 'cancel'">{{ __('Cancel document') }}</x-button>
    @endif
    @if (app(\App\Support\Documents\Reversals::class)->canReverse($document) && $user->can("$key.reverse"))
        <x-button variant="ghost" x-on:click="ask = 'reverse'">{{ __('Reverse') }}</x-button>
    @endif
    @if ($printRoute && $user->can("$key.print"))
        <x-print-button :url="$printRoute" :type="$document->documentType()" />
    @endif

    <div x-show="ask" x-cloak class="mt-2 flex w-full flex-wrap items-end gap-2 rounded-md bg-sunken p-3">
        <div x-show="ask === 'reverse'"><x-date-input :label="__('Reversal date')" wire:model="reverseDate" /></div>
        <x-input :label="__('Reason')" wire:model="actionReason" class="min-w-64 flex-1" />
        <x-button x-show="ask === 'cancel'" variant="danger" wire:click="cancelDocument" x-on:click="ask = null">{{ __('Cancel document') }}</x-button>
        <x-button x-show="ask === 'draft'" wire:click="returnDocumentToDraft" x-on:click="ask = null">{{ __('Return to draft') }}</x-button>
        <x-button x-show="ask === 'post'" wire:click="postDocumentAction" x-on:click="ask = null">{{ __('Override lock and post') }}</x-button>
        <x-button x-show="ask === 'reverse'" variant="danger" wire:click="reverseDocument" x-on:click="ask = null">{{ __('Reverse document') }}</x-button>
        <x-button variant="ghost" x-on:click="ask = null">{{ __('Close') }}</x-button>
    </div>
</div>
