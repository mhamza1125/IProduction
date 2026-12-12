<?php

namespace App\Modules\Core\Console;

use App\Models\User;
use App\Modules\Core\Notifications\DailyDigest;
use App\Modules\Core\Services\MailSettings;
use App\Modules\Core\Services\NotificationPreferences;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily email summary (P15) for users who chose "digest" for a type: the
 * notifications of the last 24 hours, one email. Does nothing while email is off.
 */
class SendDigests extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Email each user who asked for it a summary of the day\'s notifications';

    public function handle(MailSettings $mail, NotificationPreferences $prefs): int
    {
        if (! $mail->enabled()) {
            $this->line('Email is off: no digests sent.');

            return self::SUCCESS;
        }
        $sent = 0;
        $users = User::query()->where('is_active', true)->whereIn('id', DB::table('notification_preferences')->where('channel', 'digest')->select('user_id'))->get();
        foreach ($users as $user) {
            $types = DB::table('notification_preferences')->where('user_id', $user->id)->where('channel', 'digest')->pluck('type')->all();
            $classes = $prefs->classesFor($types);
            $items = $user->notifications()->whereIn('type', $classes)->where('created_at', '>=', now()->subDay())->orderBy('created_at')->get()
                ->map(fn ($n) => ['title' => (string) ($n->data['title'] ?? ''), 'message' => (string) ($n->data['message'] ?? '')])->values()->all();
            if ($items !== [] && $user->email) {
                $user->notify(new DailyDigest($items));
                $sent++;
            }
        }
        $this->info("{$sent} digests queued.");

        return self::SUCCESS;
    }
}
