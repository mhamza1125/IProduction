<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One email a day with the day's notifications (P15). */
class DailyDigest extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param  list<array{title: string, message: string}>  $items */
    public function __construct(public readonly array $items) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject(__(':n notifications today', ['n' => count($this->items)]));
        foreach ($this->items as $i) {
            $m->line('• '.$i['title'].($i['message'] !== '' ? ': '.$i['message'] : ''));
        }

        return $m;
    }
}
