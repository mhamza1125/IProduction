<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Notifications\ApprovalRequested;
use App\Modules\Core\Notifications\DocumentReturned;
use App\Modules\Core\Notifications\QueuedMail;
use App\Modules\Core\Notifications\SystemAlert;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Per user, per notification type: in_app (default), email, both, digest (in
 * the app plus one email a day) or off (P15). In-app notifications are stored
 * at once; email copies go through the queue (retried; failures reach the
 * administrators' bell). With email off, nothing tries to send.
 */
class NotificationPreferences
{
    public const CHANNELS = ['in_app' => 'In the app', 'email' => 'Email only', 'both' => 'App and email', 'digest' => 'App + daily email summary', 'off' => 'Off'];

    /**
     * Types that are off until the user turns them on (Y3: the bell already
     * counts documents awaiting approval, so a notice per draft is opt-in).
     *
     * @var array<string, string>
     */
    public const DEFAULT_CHANNELS = ['approval_requested' => 'off'];

    /** type => description (keyed registry: modules add their types). */
    /** @var array<string, string> */
    private static array $types = [
        'system_alerts' => 'System alerts (backups, failed jobs, scheduled tasks)',
        'document_returned' => 'A document of mine was returned to draft or rejected',
        'approval_requested' => 'A document waits for my approval',
    ];

    /** type => notification class (used by the daily digest). */
    /** @var array<string, class-string> */
    private static array $classes = [
        'system_alerts' => SystemAlert::class,
        'document_returned' => DocumentReturned::class,
        'approval_requested' => ApprovalRequested::class,
    ];

    /** @param  class-string<Notification>  $class */
    public static function register(string $type, string $description, string $class): void
    {
        self::$types[$type] = $description;
        self::$classes[$type] = $class;
    }

    /**
     * @param  list<string>  $types
     * @return list<class-string>
     */
    public function classesFor(array $types): array
    {
        return array_values(array_intersect_key(self::$classes, array_flip($types)));
    }

    /** @return array<string, string> */
    public function types(): array
    {
        return self::$types;
    }

    public function __construct(private readonly MailSettings $mail) {}

    public function channel(User $user, string $type): string
    {
        $channel = DB::table('notification_preferences')->where('user_id', $user->id)->where('type', $type)->value('channel');

        return is_string($channel) && isset(self::CHANNELS[$channel]) ? $channel : (self::DEFAULT_CHANNELS[$type] ?? 'in_app');
    }

    public function set(User $user, string $type, string $channel): void
    {
        abort_unless(isset(self::$types[$type]) && isset(self::CHANNELS[$channel]), 422);
        DB::table('notification_preferences')->updateOrInsert(['user_id' => $user->id, 'type' => $type], ['channel' => $channel, 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * Sends a notification to users following their preferences.
     *
     * @param  iterable<User>  $users
     */
    public function send(iterable $users, Notification $notification, string $type): void
    {
        foreach ($users as $user) {
            $channel = $this->channel($user, $type);
            if (in_array($channel, ['in_app', 'both', 'digest'], true)) {
                $user->notifyNow($notification, ['database']);
            }
            if (in_array($channel, ['email', 'both'], true) && $this->mail->enabled() && $user->email) {
                $user->notify(new QueuedMail($notification));
            }
        }
    }
}
