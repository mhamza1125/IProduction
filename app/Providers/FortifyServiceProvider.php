<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use App\Support\Security\AccountLockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Deactivated users cannot sign in, even with the right password.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $login = trim($request->string(Fortify::username())->toString());
            $user = User::query()
                ->where(fn ($q) => $q->where('email', $login)->orWhere('username', $login))
                ->first();

            if ($user === null) {
                return null;
            }

            // Locked after repeated wrong passwords (P16): refused even with the right one.
            $lockout = app(AccountLockout::class);
            if ($lockout->isLocked($user)) {
                throw ValidationException::withMessages([
                    Fortify::username() => __('This account is locked after too many wrong passwords. Try again after :time or ask your administrator.', ['time' => $user->locked_until?->format('H:i')]),
                ]);
            }

            if (! Hash::check($request->string('password')->toString(), $user->password)) {
                $lockout->failed($user);

                return null;
            }

            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'This account has been deactivated. Contact your administrator.',
                ]);
            }

            $lockout->succeeded($user);

            return $user;
        });

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
    }
}
