{{-- Profile: plain forms posting to Fortify's endpoints. --}}
@php
    $user = auth()->user();
    $status = session('status');
    $twoFactorEnabled = ! is_null($user->two_factor_secret);
    $twoFactorConfirmed = ! is_null($user->two_factor_confirmed_at);
    // Selects the saved language (component attributes do not compile @js).
    $localeInit = '$el.value = '.\Illuminate\Support\Js::from($user->locale ?? '');
@endphp

<x-layouts::app :title="__('Profile')">
    <x-page-header :title="__('Profile')" :description="__('Your account details, password and two-factor authentication.')" />

    <div class="max-w-2xl space-y-6">
        {{-- Profile information --}}
        <form method="POST" action="{{ route('user-profile-information.update') }}">
            @csrf
            @method('PUT')
            <x-card :title="__('Account')">
                <div class="space-y-4">
                    <x-input :label="__('Name')" name="name" :value="old('name', $user->name)" required />
                    @error('name', 'updateProfileInformation') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    <x-input :label="__('Email')" name="email" type="email" :value="old('email', $user->email)" required />
                    @error('email', 'updateProfileInformation') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                </div>
                <x-slot:footer>
                    @if ($status === 'profile-information-updated')
                        <span class="me-auto text-sm text-success">{{ __('Saved.') }}</span>
                    @endif
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>

        {{-- Language --}}
        <form method="POST" action="{{ route('profile.language') }}">
            @csrf
            @method('PUT')
            <x-card :title="__('Language')">
                <x-select :label="__('Interface language')" name="locale" :options="\App\Support\Localization::available()" :placeholder="__('Company default')"
                    :help="__('Dates and amounts follow the company settings.')" x-data :x-init="$localeInit" />
                <x-slot:footer>
                    @if ($status === 'language-updated')
                        <span class="me-auto text-sm text-success">{{ __('Saved.') }}</span>
                    @endif
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>

        <livewire:core::profile.notification-settings />

        {{-- Password --}}
        <form method="POST" action="{{ route('user-password.update') }}">
            @csrf
            @method('PUT')
            <x-card :title="__('Password')">
                <div class="space-y-4">
                    <x-input :label="__('Current password')" name="current_password" type="password" required autocomplete="current-password" />
                    @error('current_password', 'updatePassword') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    <x-input :label="__('New password')" name="password" type="password" required autocomplete="new-password" />
                    @error('password', 'updatePassword') <p class="text-xs text-danger">{{ $message }}</p> @enderror
                    <x-input :label="__('Confirm new password')" name="password_confirmation" type="password" required autocomplete="new-password" />
                </div>
                <x-slot:footer>
                    @if ($status === 'password-updated')
                        <span class="me-auto text-sm text-success">{{ __('Password changed.') }}</span>
                    @endif
                    <x-button type="submit">{{ __('Change password') }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>

        {{-- Two-factor authentication --}}
        <x-card :title="__('Two-factor authentication')" :description="__('Require a code from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy) when signing in.')">
            @if (! $twoFactorConfirmed && app(\App\Support\Security\SecurityPolicy::class)->requiresTwoFactor($user))
                <p class="mb-3 text-sm font-medium text-warning">{{ __('Your role requires two-factor sign-in. Turn it on to use the rest of the system.') }}</p>
            @endif
            @error('two_factor') <p class="mb-3 text-sm text-danger">{{ $message }}</p> @enderror
            @if (! $twoFactorEnabled)
                <p class="text-sm text-muted">{{ __('Two-factor authentication is') }} <strong>{{ __('off') }}</strong>.</p>
                <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-4">
                    @csrf
                    <x-button type="submit">{{ __('Turn on') }}</x-button>
                </form>
            @elseif (! $twoFactorConfirmed)
                <p class="text-sm text-muted">{{ __('Scan this QR code with your authenticator app, then enter the 6-digit code to finish.') }}</p>
                <div class="mt-4 inline-block rounded-md bg-surface p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-4 flex items-end gap-3">
                    @csrf
                    <x-input :label="__('Code')" name="code" inputmode="numeric" autocomplete="one-time-code" required class="w-40" />
                    <x-button type="submit">{{ __('Confirm') }}</x-button>
                </form>
                @error('code', 'confirmTwoFactorAuthentication') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            @else
                <p class="text-sm text-muted">{{ __('Two-factor authentication is') }} <strong class="text-success">{{ __('on') }}</strong>.</p>

                @if (in_array($status, ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true))
                    <p class="mt-4 text-sm text-muted">{{ __('Store these recovery codes somewhere safe. Each one can be used once if you lose your phone.') }}</p>
                    <div class="mt-2 grid grid-cols-2 gap-1 rounded-md bg-hover p-3 font-mono text-sm">
                        @foreach ($user->recoveryCodes() as $code)
                            <span>{{ $code }}</span>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 flex gap-2">
                    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                        @csrf
                        <x-button type="submit" variant="secondary">{{ __('New recovery codes') }}</x-button>
                    </form>
                    <form method="POST" action="{{ route('two-factor.disable') }}">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" variant="danger">{{ __('Turn off') }}</x-button>
                    </form>
                </div>
            @endif
        </x-card>
    </div>
</x-layouts::app>
