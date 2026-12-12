<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the creator that their document was returned to draft, and why (P15). */
class DocumentReturned extends Notification
{
    public function __construct(public readonly string $number, public readonly string $reason, public readonly ?string $url = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['title' => __(':number returned to draft', ['number' => $this->number]), 'message' => $this->reason, 'level' => 'warning', 'url' => $this->url, 'key' => null];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject(__(':number returned to draft', ['number' => $this->number]))->line($this->reason);

        return $this->url ? $m->action(__('Open'), $this->url) : $m;
    }
}
