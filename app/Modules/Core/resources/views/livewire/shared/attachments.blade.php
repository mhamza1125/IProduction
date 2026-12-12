<div>
    <ul class="divide-y divide-line">
        @forelse ($attachments as $file)
            <li class="flex items-center gap-3 py-2 text-sm" wire:key="att-{{ $file->id }}">
                <a href="{{ route('core.attachments.download', $file) }}" class="min-w-0 flex-1 truncate font-medium text-link hover:underline">{{ $file->original_name }}</a>
                <span class="shrink-0 text-xs text-subtle">{{ $file->humanSize() }} · {{ $file->uploader?->name }} · @date($file->created_at)</span>
                @if ($canEdit)
                    <button type="button" wire:click="delete({{ $file->id }})" wire:confirm="Remove {{ $file->original_name }}?" class="text-subtle hover:text-danger">
                        <x-icon name="trash" class="size-4" /><span class="sr-only">{{ __('Remove') }}</span>
                    </button>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-subtle">{{ __('No attachments.') }}</li>
        @endforelse
    </ul>

    @if ($canEdit)
        {{-- Upload is enabled once files are chosen: submitting with none breaks Livewire's uploader. --}}
        <form wire:submit="attachFiles" x-data="{ chosen: false, sending: false }" x-on:attachments-saved.window="chosen = false; $refs.picker.value = ''"
              x-on:livewire-upload-start="sending = true" x-on:livewire-upload-finish="sending = false" x-on:livewire-upload-error="sending = false; chosen = false"
              class="mt-3 flex flex-wrap items-center gap-2">
            <input type="file" x-ref="picker" wire:model.live="files" multiple x-on:change="chosen = $event.target.files.length > 0" aria-label="{{ __('Files to attach') }}"
                   class="text-sm text-muted file:me-3 file:rounded-md file:border-0 file:bg-hover file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-fg">
            <x-button type="submit" size="sm" variant="secondary" x-bind:disabled="! chosen || sending">{{ __('Upload') }}</x-button>
            <span wire:loading wire:target="files" class="text-xs text-subtle">{{ __('Uploading…') }}</span>
        </form>
        @error('files') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
        @error('files.*') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
        <p class="mt-1 text-xs text-subtle">{{ __('PDF, images, Excel, Word or text. Up to') }} {{ \App\Modules\Core\Models\Attachment::MAX_KB / 1024 }} {{ __('MB each.') }}</p>
    @endif
</div>
