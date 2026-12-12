<div>
    <x-page-header :title="__('Settings')" :description="__('Optional email. It is off by default because many installations have no internet; notifications always appear in the app.')" />
    @include('core::settings-tabs')
    <form wire:submit="save" data-save-shortcut class="max-w-2xl">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-checkbox wire:model="enabled" :label="__('Send email')" :help="__('Users then choose per notification type in their profile.')" class="sm:col-span-2" />
                <x-input :label="__('SMTP server')" wire:model="host" :placeholder="__('e.g. smtp.example.com')" />
                <x-input :label="__('Port')" type="number" min="1" max="65535" wire:model="port" />
                <x-select :label="__('Encryption')" wire:model="encryption" :options="['starttls' => 'STARTTLS (587)', 'tls_implicit' => 'TLS (465)', 'none' => __('None')]" />
                <x-input :label="__('Username')" wire:model="username" autocomplete="off" />
                <x-input :label="__('Password')" type="password" wire:model="password" autocomplete="new-password" :help="$hasPassword ? __('Saved. Leave empty to keep it.') : ''" />
                <x-input :label="__('From address')" type="email" wire:model="from_address" />
                <x-input :label="__('From name')" wire:model="from_name" />
            </div>
            @can('settings.edit')
                <x-slot:footer>
                    <x-button type="button" variant="secondary" wire:click="sendTest">{{ __('Send a test email to me') }}</x-button>
                    <x-button type="submit">{{ __('Save') }}</x-button>
                </x-slot:footer>
            @endcan
        </x-card>
    </form>
</div>
