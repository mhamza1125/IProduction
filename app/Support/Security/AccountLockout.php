<?php

namespace App\Support\Security;

use App\Models\User;
use App\Modules\Core\Services\Alerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Locks an account after repeated wrong passwords and signs users out
 * everywhere when their password changes (P16). Settings › Security sets the
 * number of attempts and the lock time; an administrator can unlock early.
 */
class AccountLockout
{
    public function __construct(private readonly SecurityPolicy $policy) {}

    public function isLocked(User $user): bool
    {
        return $user->locked_until !== null && $user->locked_until->isFuture();
    }

    /** Records a wrong password; locks the account when the limit is reached. */
    public function failed(User $user): void
    {
        $limit = $this->policy->int('security.lockout_attempts', 0, 1000);
        if ($limit === 0) {
            return;
        }
        $failed = $user->failed_logins + 1;
        if ($failed < $limit) {
            $user->forceFill(['failed_logins' => $failed])->saveQuietly();

            return;
        }
        $minutes = $this->policy->int('security.lockout_minutes', 1, 10080);
        $user->forceFill(['failed_logins' => 0, 'locked_until' => now()->addMinutes($minutes)])->saveQuietly();
        activity('security')->performedOn($user)->event('locked')->withProperties(['attempts' => $failed, 'minutes' => $minutes, 'ip' => request()->ip()])->log('Account locked after wrong passwords');
        app(Alerts::class)->toAdmins(
            __('Account locked: :name', ['name' => $user->name]),
            __(':n wrong passwords in a row; locked for :m minutes. Unlock it in Settings › Users if this was the user.', ['n' => $failed, 'm' => $minutes]),
            'warning', route('core.users.edit', $user), 'lockout:'.$user->id,
        );
    }

    public function succeeded(User $user): void
    {
        if ($user->failed_logins !== 0 || $user->locked_until !== null) {
            $user->forceFill(['failed_logins' => 0, 'locked_until' => null])->saveQuietly();
        }
    }

    public function unlock(User $user): void
    {
        $user->forceFill(['failed_logins' => 0, 'locked_until' => null])->saveQuietly();
        activity('security')->performedOn($user)->event('unlocked')->log('Account unlocked');
    }

    /**
     * Ends the user's other sessions and "remember me" logins, e.g. after a
     * password change. Sessions are removed from the database session store
     * (the default driver); the remember token is replaced for every driver.
     */
    public function signOutEverywhere(User $user, ?string $exceptSessionId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)
                ->when($exceptSessionId !== null, fn ($q) => $q->where('id', '!=', $exceptSessionId))->delete();
        }
    }
}
