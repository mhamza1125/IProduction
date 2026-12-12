<?php

namespace App\Modules\Core\Livewire\Inbox;

use App\Models\User;
use App\Modules\Core\Services\ApprovalInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

/** Top-bar bell: unread alerts plus what is waiting for the user's approval. */
class Bell extends Component
{
    public function render(ApprovalInbox $inbox): View
    {
        /** @var User $user */
        $user = auth()->user();

        return view('core::livewire.inbox.bell', [
            'alerts' => $user->unreadNotifications()->count(),
            // Counted over every document type: kept for 30 seconds, as the bell is on
            // every page and polls each minute (the Inbox page itself is always live).
            'approvals' => Cache::remember("inbox.approvals.{$user->id}", 30, fn () => $inbox->count($user)),
        ]);
    }
}
