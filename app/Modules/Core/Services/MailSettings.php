<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Optional email (P15). Off by default: installations are often offline, so
 * nothing is sent unless an administrator turns it on and fills in an SMTP
 * server in Settings › Email. The password is stored encrypted.
 */
class MailSettings
{
    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        try {
            return (bool) $this->settings->get('mail.enabled', false) && (string) $this->settings->get('mail.host') !== '';
        } catch (Throwable) {
            return false;
        }
    }

    /** Points Laravel's mailer at the configured SMTP server (called at boot). */
    public function apply(): void
    {
        if (! $this->enabled()) {
            return;
        }
        $password = (string) $this->settings->get('mail.password');
        try {
            $password = $password === '' ? '' : Crypt::decryptString($password);
        } catch (Throwable) {
            $password = '';
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => (string) $this->settings->get('mail.host'),
            'mail.mailers.smtp.port' => (int) ($this->settings->get('mail.port') ?: 587),
            'mail.mailers.smtp.scheme' => $this->settings->get('mail.encryption') === 'tls_implicit' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => $this->settings->get('mail.username') ?: null,
            'mail.mailers.smtp.password' => $password ?: null,
            'mail.from.address' => (string) ($this->settings->get('mail.from_address') ?: $this->settings->get('company.email') ?: 'erp@localhost'),
            'mail.from.name' => (string) ($this->settings->get('mail.from_name') ?: $this->settings->get('company.name')),
        ]);
    }

    /** @param  array<string, mixed>  $values  enabled, host, port, encryption, username, password (null = keep), from_address, from_name */
    public function save(array $values): void
    {
        $data = [];
        foreach (['enabled', 'host', 'port', 'encryption', 'username', 'from_address', 'from_name'] as $k) {
            $data['mail.'.$k] = $values[$k] ?? null;
        }
        if (($values['password'] ?? null) !== null && $values['password'] !== '') {
            $data['mail.password'] = Crypt::encryptString((string) $values['password']);
        }
        $this->settings->setMany($data);
        activity('settings')->event('updated')->withProperties(['attributes' => array_diff_key($data, ['mail.password' => true]) + ['password_changed' => isset($data['mail.password'])]])->log('Changed email settings');
    }
}
