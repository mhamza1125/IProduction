<?php

namespace App\Modules\Finance\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Cheques that come due in the next days (P25): received to deposit, issued to be presented. */
class ChequesDue extends Notification
{
    public function __construct(public readonly int $received, public readonly int $issued, public readonly string $until) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['title' => __('Cheques due by :date', ['date' => $this->until]),
            'message' => __(':r received to deposit, :i issued to be presented.', ['r' => $this->received, 'i' => $this->issued]),
            'level' => 'info', 'url' => route('finance.cheques.index'), 'key' => 'cheques-due:'.now()->toDateString()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->toArray($notifiable);

        return (new MailMessage)->subject((string) $a['title'])->line((string) $a['message'])->action(__('Open'), (string) $a['url']);
    }
}
