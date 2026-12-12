<x-layouts::guest>
    <x-slot:heading>{{ __('Confirm your password') }}</x-slot:heading>

    <p class="mb-4 text-sm text-muted">{{ __('This is a secure area. Please confirm your password to continue.') }}</p>

    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-4">
        @csrf
        <x-input :label="__('Password')" name="password" type="password" required autofocus autocomplete="current-password" />
        <x-button type="submit" class="w-full">{{ __('Confirm') }}</x-button>
    </form>
</x-layouts::guest>
