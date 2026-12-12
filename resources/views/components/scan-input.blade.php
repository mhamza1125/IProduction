{{--
    <x-scan-input /> : field for a keyboard-wedge barcode scanner (it types the code and presses Enter).
    Calls the component's scan(code) action; the action may dispatch "focus-field" with the
    wire:model name of the field to type into next (e.g. the quantity of the scanned line).
--}}
@props(['label' => null])
<div x-data="{ code: '' }"
     x-on:focus-field.window="$nextTick(() => { const el = document.querySelector('[wire\\:model=&quot;' + $event.detail.field + '&quot;], [wire\\:model\\.blur=&quot;' + $event.detail.field + '&quot;]'); if (el) { el.focus(); el.select && el.select(); } })"
     {{ $attributes->merge(['class' => 'flex items-end gap-2']) }}>
    <label class="block text-sm">
        <span class="font-medium text-muted">{{ $label ?? __('Scan barcode') }}</span>
        <input type="text" x-model="code" autocomplete="off" inputmode="text" data-scan-input
               x-on:keydown.enter.prevent="if (code.trim() !== '') { $wire.scan(code.trim()); code = ''; }"
               placeholder="{{ __('Scan or type a code, then Enter') }}"
               class="mt-1 block w-72 rounded-md border-0 bg-surface py-2 text-sm text-fg ring-1 ring-inset ring-line-strong focus:ring-2 focus:ring-brand-600">
    </label>
</div>
