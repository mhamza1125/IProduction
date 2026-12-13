<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Notifications\ApprovalRequested;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentStatus;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Throwable;

/**
 * Tells the users who can give a draft's next approval level that it is
 * waiting (Y3): in the app, or by email when they chose it (P15). Never the
 * creator; sent when a user creates a draft that needs approval and when a
 * level is given and another one follows.
 */
class ApprovalNotices
{
    public function notify(Model&Document $doc): void
    {
        try {
            if ($doc->getAttribute('status') !== DocumentStatus::DRAFT || auth()->id() === null) {
                return;
            }
            $limits = app(ApprovalLimits::class);
            $next = $limits->next($doc);
            if ($next === null) {
                return;
            }
            $permission = $limits->permissionFor($doc);
            if (! Permission::query()->where('name', $permission)->exists()) {
                return;
            }
            $given = $limits->valid($doc)->pluck('user_id')->filter()->all();
            $users = User::permission($permission)->where('is_active', true)->whereNotIn('id', array_filter([$doc->getAttribute('created_by'), auth()->id(), ...$given]))
                ->limit(50)->get();
            if ($users->isEmpty()) {
                return;
            }
            $what = __(':type :number', ['type' => class_basename($doc), 'number' => (string) $doc->getAttribute('number')]).($next['level'] > 1 ? ' · '.__('level :n (:label)', ['n' => $next['level'], 'label' => $next['label']]) : '');
            $url = route('mobile.approval', ['type' => $doc->documentType(), 'id' => $doc->getKey()]);
            app(NotificationPreferences::class)->send($users, new ApprovalRequested((string) $doc->getAttribute('number'), $what, $url), 'approval_requested');
        } catch (Throwable $e) {
            // A notice must never stop the document from being saved.
            report($e);
        }
    }
}
