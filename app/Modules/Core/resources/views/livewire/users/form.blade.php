<div>
    <x-page-header :title="$user ? 'Edit user' : 'New user'" :description="$user?->email" />

    @if ($user && $user->locked_until?->isFuture())
        <div class="mb-4 flex max-w-2xl items-center justify-between gap-3 rounded-md border border-line bg-surface p-3 text-sm">
            <span class="text-warning">{{ __('Locked after too many wrong passwords until :time.', ['time' => $user->locked_until->format('d-m-Y H:i')]) }}</span>
            @can('users.edit') <x-button type="button" variant="secondary" wire:click="unlock">{{ __('Unlock') }}</x-button> @endcan
        </div>
    @endif

    <form wire:submit="save" data-save-shortcut class="max-w-2xl">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Name')" wire:model="name" required autofocus class="sm:col-span-2" />
                <x-input :label="__('Email')" type="email" wire:model="email" required autocomplete="off" />
                <x-input :label="__('Username')" wire:model="username" autocomplete="off" :help="__('Optional. Can be used instead of the email to sign in.')" />
                <x-input label="{{ $user ? 'New password' : 'Password' }}" type="password" wire:model="password"
                         :required="! $user" autocomplete="new-password"
                         :help="$user ? 'Leave blank to keep the current password.' : null" />
                <x-input :label="__('Confirm password')" type="password" wire:model="password_confirmation" :required="! $user" autocomplete="new-password" />

                <div class="sm:col-span-2">
                    <p class="mb-2 text-sm font-medium text-muted">{{ __('Roles') }}</p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @forelse ($allRoles as $role)
                            <x-checkbox wire:model="roles" value="{{ $role }}" :label="$role" />
                        @empty
                            <p class="text-sm text-subtle">{{ __('No roles yet.') }} <a href="{{ route('core.roles.create') }}" class="text-link hover:underline">{{ __('Create one') }}</a>.</p>
                        @endforelse
                    </div>
                    @error('roles') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <x-checkbox wire:model="is_active" :label="__('Active')" :help="__('Inactive users cannot sign in.')" />
                    @error('is_active') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <x-slot:footer>
                <x-button variant="secondary" :href="route('core.users.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
