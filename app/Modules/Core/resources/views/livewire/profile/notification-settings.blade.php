<form wire:submit="save">
<x-form-errors />
    <x-card :title="__('Notifications')">
        @unless ($mailOn)<p class="mb-3 text-sm text-muted">{{ __('Email is off in this installation: notifications appear in the app only.') }}</p>@endunless
        <div class="space-y-3">
            @foreach ($types as $type => $description)
                <x-select :label="__($description)" wire:model="channels.{{ $type }}" :options="array_map(fn ($o) => __($o), $options)" />
            @endforeach
        </div>
        <x-slot:footer><x-button type="submit">{{ __('Save') }}</x-button></x-slot:footer>
    </x-card>
</form>
