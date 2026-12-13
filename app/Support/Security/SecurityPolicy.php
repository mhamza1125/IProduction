<?php

namespace App\Support\Security;

use App\Models\User;
use App\Modules\Core\Services\Settings;
use Illuminate\Support\Str;
use Throwable;

/**
 * Company security settings (P16), read from Settings with safe defaults so a
 * fresh or broken database never weakens a control. Changed on Settings › Security.
 */
class SecurityPolicy
{
    /** setting key => default */
    public const DEFAULTS = [
        // Content-Security-Policy: enforce, report (Report-Only header) or off.
        'security.csp' => 'enforce',
        'security.password_min' => 10,
        'security.password_mixed_case' => false,
        'security.password_symbols' => false,
        // Lock an account after this many wrong passwords in a row (0 = never), for this long.
        'security.lockout_attempts' => 10,
        'security.lockout_minutes' => 15,
        // Sign out after this many idle minutes.
        'security.idle_minutes' => 120,
        // The phone area (/m, Y3) signs out sooner: phones are lost more often than desks.
        'security.mobile_idle_minutes' => 30,
        // Users holding any of these permissions must turn on two-factor sign-in.
        'security.require_2fa' => false,
        'security.require_2fa_permissions' => 'settings.edit, users.*, roles.*, *.approve, *.post, credit.override',
    ];

    public function __construct(private readonly Settings $settings) {}

    public function get(string $key): mixed
    {
        try {
            return $this->settings->get($key, self::DEFAULTS[$key] ?? null);
        } catch (Throwable) {
            return self::DEFAULTS[$key] ?? null;
        }
    }

    public function cspMode(): string
    {
        $mode = (string) $this->get('security.csp');

        return in_array($mode, ['enforce', 'report', 'off'], true) ? $mode : 'enforce';
    }

    public function int(string $key, int $min, int $max): int
    {
        return max($min, min($max, (int) $this->get($key)));
    }

    /** @return list<string> permission patterns that make two-factor sign-in mandatory */
    public function twoFactorPatterns(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->get('security.require_2fa_permissions')))));
    }

    /** Whether this user's permissions make two-factor sign-in mandatory. */
    public function requiresTwoFactor(User $user): bool
    {
        if (! (bool) $this->get('security.require_2fa')) {
            return false;
        }
        $patterns = $this->twoFactorPatterns();
        foreach ($user->getAllPermissions()->pluck('name') as $permission) {
            if (Str::is($patterns, (string) $permission)) {
                return true;
            }
        }

        return false;
    }
}
