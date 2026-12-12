<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email copy of a notification, sent through the queue with retries (P15).
 */
class QueuedMail extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between tries */
    public array $backoff = [60, 300];

    /** Sent only once the transaction that raised it commits. */
    public function __construct(public readonly Notification $inner)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if (method_exists($this->inner, 'toMail')) {
            return $this->inner->toMail($notifiable);
        }
        $data = method_exists($this->inner, 'toArray') ? $this->inner->toArray($notifiable) : [];

        return (new MailMessage)->subject((string) ($data['title'] ?? config('app.name')))->line((string) ($data['message'] ?? ''));
    }
}
