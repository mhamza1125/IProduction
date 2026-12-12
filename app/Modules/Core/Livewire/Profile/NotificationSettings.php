<?php

namespace App\Modules\Core\Livewire\Profile;

use App\Modules\Core\Services\MailSettings;
use App\Modules\Core\Services\NotificationPreferences;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** A user's own notification preferences (P15), on the profile page. */
class NotificationSettings extends Component
{
    /** @var array<string, string> type => channel */
    public array $channels = [];

    public function mount(NotificationPreferences $prefs): void
    {
        $user = auth()->user();
        abort_if($user === null, 403);
        foreach (array_keys($prefs->types()) as $type) {
            $this->channels[$type] = $prefs->channel($user, $type);
        }
    }

    public function save(NotificationPreferences $prefs): void
    {
        $user = auth()->user();
        abort_if($user === null, 403);
        $this->validate(['channels' => ['array'], 'channels.*' => ['required', Rule::in(array_keys(NotificationPreferences::CHANNELS))]]);
        foreach (array_intersect_key($this->channels, $prefs->types()) as $type => $channel) {
            $prefs->set($user, (string) $type, (string) $channel);
        }
        $this->dispatch('toast', message: __('Notification settings saved.'));
    }

    public function render(NotificationPreferences $prefs, MailSettings $mail): View
    {
        return view('core::livewire.profile.notification-settings', ['types' => $prefs->types(), 'options' => NotificationPreferences::CHANNELS, 'mailOn' => $mail->enabled()]);
    }
}
