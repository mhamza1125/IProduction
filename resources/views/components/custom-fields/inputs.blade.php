{{-- Custom field inputs (Y1), bound to $custom on a component using WithCustomFields. --}}
@props(['entity', 'columns' => 'sm:grid-cols-2 lg:grid-cols-3'])
@php($fields = app(\App\Modules\Core\Services\CustomFields::class)->fields($entity))
@if ($fields->isNotEmpty())
    <div {{ $attributes->merge(['class' => "grid gap-4 $columns"]) }}>
        @foreach ($fields as $f)
            @switch($f->type)
                @case('long_text')
                    <x-textarea :label="$f->label" wire:model="custom.{{ $f->key }}" :help="$f->help" :required="$f->is_required" rows="2" />
                    @break
                @case('date')
                    <x-date-input :label="$f->label" wire:model="custom.{{ $f->key }}" :help="$f->help" :required="$f->is_required" />
                    @break
                @case('boolean')
                    <div class="pt-6"><x-checkbox wire:model="custom.{{ $f->key }}" :label="$f->label" /></div>
                    @break
                @case('choice')
                    <x-select :label="$f->label" wire:model="custom.{{ $f->key }}" :options="array_combine($f->options ?? [], $f->options ?? [])" :placeholder="__('None')" :help="$f->help" :required="$f->is_required" />
                    @break
                @case('multi_choice')
                    <fieldset>
                        <legend class="mb-1 text-sm font-medium">{{ $f->label }}@if ($f->is_required) *@endif</legend>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($f->options ?? [] as $option)
                                <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" wire:model="custom.{{ $f->key }}" value="{{ $option }}" class="size-4 rounded border-line-strong bg-surface"> {{ $option }}</label>
                            @endforeach
                        </div>
                        @if ($f->help)<p class="mt-1 text-xs text-subtle">{{ $f->help }}</p>@endif
                        @error("custom.{$f->key}")<p class="mt-1 text-xs text-danger">{{ $message }}</p>@enderror
                    </fieldset>
                    @break
                @default
                    <x-input :label="$f->label" wire:model="custom.{{ $f->key }}" :help="$f->help" :required="$f->is_required" :type="in_array($f->type, ['number', 'decimal'], true) ? 'number' : 'text'" :step="$f->type === 'decimal' ? 'any' : null" />
            @endswitch
        @endforeach
    </div>
@endif
