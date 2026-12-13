<div>
    <x-page-header :title="__('Settings')" :description="__('Sign-in, password and browser protection rules for everyone in the company. See docs/SECURITY.md for the full list of controls.')" />
    @include('core::settings-tabs')
    <form wire:submit="save" data-save-shortcut class="max-w-3xl space-y-6">
<x-form-errors />
        <x-card :title="__('Passwords and sign-in')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Minimum password length')" type="number" min="8" max="128" wire:model="password_min" :help="__('Passwords always need letters and numbers.')" />
                <div class="space-y-2 pt-6">
                    <x-checkbox wire:model="password_mixed_case" :label="__('Require upper and lower case')" />
                    <x-checkbox wire:model="password_symbols" :label="__('Require a symbol')" />
                </div>
                <x-input :label="__('Lock an account after this many wrong passwords')" type="number" min="0" max="1000" wire:model="lockout_attempts" :help="__('0 never locks. Administrators are alerted when an account locks.')" />
                <x-input :label="__('Lock for (minutes)')" type="number" min="1" max="10080" wire:model="lockout_minutes" />
                <x-input :label="__('Sign out after idle (minutes)')" type="number" min="5" max="1440" wire:model="idle_minutes" />
                <x-input :label="__('On the phone area (minutes)')" type="number" min="5" max="1440" wire:model="mobile_idle_minutes" />
            </div>
        </x-card>

        <x-card :title="__('Two-factor sign-in')">
            <div class="space-y-4">
                <x-checkbox wire:model="require_2fa" :label="__('Require two-factor sign-in for sensitive roles')" :help="__('Users holding any of the permissions below must turn it on in their profile before using the system.')" />
                <x-input :label="__('Permissions that require it')" wire:model="require_2fa_permissions" :help="__('Comma separated; * matches anything, e.g. users.*, *.approve.')" />
            </div>
        </x-card>

        <x-card :title="__('Browser protection')">
            <x-select :label="__('Content Security Policy')" wire:model="csp" :options="['enforce' => __('Enforce (recommended)'), 'report' => __('Report only (log violations, block nothing)'), 'off' => __('Off')]"
                      :help="__('Stops the browser from running scripts that did not come from this server.')" />
            @can('settings.edit')
                <x-slot:footer>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            @endcan
        </x-card>
    </form>
</div>
