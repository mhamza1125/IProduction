{{--
    Date field shown in the regional date format (Settings › Company), stored as yyyy-mm-dd in the Livewire property.
    <x-date-input label="Order date" wire:model="order_date" required />
    Add :live="true" to send changes immediately (filters).
--}}
@props(['label' => null, 'help' => null, 'required' => false, 'live' => false])

@php
    $model = $attributes->wire('model')->value();
    $id = $attributes->get('id') ?? ($model ? 'f-'.str_replace('.', '-', $model) : 'f-'.uniqid());
    $hasError = $model && $errors->has($model);
@endphp

@php
    // Display format from the regional settings, e.g. d-m-Y → order [d, m, Y], separator "-".
    $fmt = \App\Support\Format::dateFormat();
    $sep = preg_replace('/[dmY]/', '', $fmt)[0] ?? '-';
    $order = explode($sep, $fmt);
    $mask = implode($sep, array_map(fn ($p) => $p === 'Y' ? '9999' : '99', $order));
    $placeholder = implode($sep, array_map(fn ($p) => ['d' => 'dd', 'm' => 'mm', 'Y' => 'yyyy'][$p], $order));
@endphp
<x-field :label="$label" :for="$id" :error="$model" :help="$help" :required="$required" :class="$attributes->get('class')">
    <div
        x-data="{
            value: {{ $live ? "\$wire.entangle('$model').live" : "\$wire.entangle('$model')" }},
            text: '',
            order: @js($order),
            sep: @js($sep),
            init() {
                this.text = this.toDisplay(this.value);
                this.$watch('value', (v) => { if (this.toIso(this.text) !== v) this.text = this.toDisplay(v) });
            },
            toDisplay(v) {
                if (! v || ! /^\d{4}-\d{2}-\d{2}/.test(v)) return v ?? '';
                const [Y, m, d] = v.substring(0, 10).split('-');
                const parts = { Y, m, d };
                return this.order.map((p) => parts[p]).join(this.sep);
            },
            toIso(t) {
                const bits = (t ?? '').trim().split(/[-\/.]/);
                if (bits.length !== 3) return null;
                const parts = {};
                this.order.forEach((p, i) => parts[p] = bits[i]);
                if (! /^\d{4}$/.test(parts.Y ?? '') || ! /^\d{1,2}$/.test(parts.m ?? '') || ! /^\d{1,2}$/.test(parts.d ?? '')) return null;
                return `${parts.Y}-${parts.m.padStart(2, '0')}-${parts.d.padStart(2, '0')}`;
            },
            commit() {
                const iso = this.toIso(this.text);
                this.value = this.text.trim() === '' ? null : (iso ?? this.text);
            },
            today() {
                const d = new Date();
                this.text = this.toDisplay(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`);
                this.commit();
            },
        }"
        class="relative"
    >
        <input
            type="text"
            id="{{ $id }}"
            x-model="text"
            x-on:blur="commit()"
            x-on:keydown.enter="commit()"
            x-on:keydown.t.prevent="today()"
            x-mask="{{ $mask }}"
            placeholder="{{ $placeholder }}"
            inputmode="numeric"
            autocomplete="off"
            @if ($required) required @endif
            {{ $attributes->except(['class', 'wire:model', 'wire:model.live'])->class([
                'block w-full rounded-md border-0 bg-surface px-3 py-2 text-sm tabular text-fg shadow-sm ring-1 ring-inset placeholder:text-subtle focus:ring-2 focus:ring-inset focus:ring-brand-600 disabled:bg-hover disabled:text-subtle',
                'ring-danger' => $hasError,
                'ring-line-strong' => ! $hasError,
            ]) }}
        />
    </div>
</x-field>
