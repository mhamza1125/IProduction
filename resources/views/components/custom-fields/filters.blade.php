{{-- Custom field filters for a list toolbar (Y1), bound to $cf (WithCustomFieldFilters). --}}
@props(['entity'])
@foreach (app(\App\Modules\Core\Services\CustomFields::class)->fields($entity) as $f)
    @if (in_array($f->type, ['choice', 'multi_choice'], true))
        <select wire:model.live="cf.{{ $f->key }}" aria-label="{{ $f->label }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
            <option value="">{{ $f->label }}: {{ __('all') }}</option>
            @foreach ($f->options ?? [] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
        </select>
    @elseif ($f->type === 'boolean')
        <select wire:model.live="cf.{{ $f->key }}" aria-label="{{ $f->label }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
            <option value="">{{ $f->label }}: {{ __('all') }}</option><option value="1">{{ __('Yes') }}</option><option value="0">{{ __('No') }}</option>
        </select>
    @elseif ($f->show_in_list)
        <input wire:model.live.debounce.400ms="cf.{{ $f->key }}" type="{{ $f->type === 'date' ? 'date' : 'search' }}" placeholder="{{ $f->label }}" aria-label="{{ $f->label }}" class="w-36 rounded-md border-0 bg-surface py-2 text-sm ring-1 ring-inset ring-line-strong">
    @endif
@endforeach
