<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Security\AccountLockout;
use App\Support\Security\Throttle;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    /**
     * Validate and update the user's password.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        if (($wait = Throttle::attempt('password')) !== null) {
            throw ValidationException::withMessages(['current_password' => Throttle::message($wait)])->errorBag('updatePassword');
        }

        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ], [
            'current_password.current_password' => __('The provided password does not match your current password.'),
        ])->validateWithBag('updatePassword');

        $user->forceFill([
            'password' => Hash::make($input['password']),
        ])->save();

        // Other browsers and "remember me" logins must sign in again with the new password.
        app(AccountLockout::class)->signOutEverywhere($user, request()->hasSession() ? request()->session()->getId() : null);
        activity('security')->performedOn($user)->event('password_changed')->log('Changed own password');
    }
}
