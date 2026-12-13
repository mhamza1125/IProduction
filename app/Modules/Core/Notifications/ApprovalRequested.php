<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A document is waiting for the user's approval (Y3); keyed so a document alerts once until read. */
class ApprovalRequested extends Notification
{
    public function __construct(public readonly string $number, public readonly string $what, public readonly ?string $url = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['title' => __(':number waits for your approval', ['number' => $this->number]), 'message' => $this->what, 'level' => 'info', 'url' => $this->url, 'key' => 'approval:'.$this->number];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject(__(':number waits for your approval', ['number' => $this->number]))->line($this->what);

        return $this->url ? $m->action(__('Open'), $this->url) : $m;
    }
}
