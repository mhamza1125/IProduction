<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Services\MailSettings;
use App\Modules\Core\Services\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Optional email (P15): off by default; an SMTP server the company owns.
 */
#[Title('Email settings')]
class Email extends Component
{
    public bool $enabled = false;

    public string $host = '';

    public string $port = '587';

    public string $encryption = 'starttls';

    public string $username = '';

    public string $password = '';

    public string $from_address = '';

    public string $from_name = '';

    public bool $hasPassword = false;

    public function mount(Settings $settings): void
    {
        $this->enabled = (bool) $settings->get('mail.enabled', false);
        foreach (['host', 'port', 'encryption', 'username', 'from_address', 'from_name'] as $k) {
            $this->{$k} = (string) ($settings->get('mail.'.$k) ?? $this->{$k});
        }
        $this->hasPassword = (string) $settings->get('mail.password') !== '';
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'enabled' => ['boolean'],
            'host' => [Rule::requiredIf($this->enabled), 'nullable', 'string', 'max:150'],
            'port' => [Rule::requiredIf($this->enabled), 'nullable', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(['starttls', 'tls_implicit', 'none'])],
            'username' => ['nullable', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => [Rule::requiredIf($this->enabled), 'nullable', 'email', 'max:150'],
            'from_name' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function save(MailSettings $mail): void
    {
        $this->authorize('settings.edit');
        $data = $this->validate($this->rules());
        $mail->save($data + ['password' => $this->password === '' ? null : $this->password]);
        $this->password = '';
        $this->hasPassword = $this->hasPassword || ($data['password'] ?? '') !== '';
        $this->dispatch('toast', message: __('Email settings saved.'));
    }

    public function sendTest(MailSettings $mail): void
    {
        $this->authorize('settings.edit');
        if (! $mail->enabled()) {
            $this->addError('host', __('Turn email on and save the server first.'));

            return;
        }
        $mail->apply();
        try {
            Mail::raw(__('This is a test email from :app. Email is working.', ['app' => config('app.name')]), fn ($m) => $m->to((string) auth()->user()?->email)->subject(__('Test email')));
        } catch (Throwable $e) {
            $this->addError('host', __('Could not send: :error', ['error' => mb_substr($e->getMessage(), 0, 300)]));

            return;
        }
        $this->dispatch('toast', message: __('Test email sent to :email.', ['email' => (string) auth()->user()?->email]));
    }

    public function render(): View
    {
        return view('core::livewire.settings.email');
    }
}
