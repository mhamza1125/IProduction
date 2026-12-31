{{--
    Unit conversion calculator in the top bar: a small window that can be dragged around.
    Reads the units and the general conversions of Settings › Units (item-specific ones are
    left out) and writes nothing. Conversions chain: dozen → piece and piece → carton give
    dozen → carton. Display only; documents convert with Core\Services\UnitConverter.
--}}
@php
    $calcConversions = \App\Modules\Core\Models\UnitConversion::query()->whereNull('item_id')->get(['from_unit_id', 'to_unit_id', 'factor'])
        ->map(fn ($c) => [$c->from_unit_id, $c->to_unit_id, (string) $c->factor])->values();
    // Only units that take part in a conversion can be converted: the others are left out.
    $calcUnitIds = $calcConversions->flatMap(fn ($c) => [$c[0], $c[1]])->unique()->all();
    $calcUnits = \App\Modules\Core\Models\Unit::query()->where('is_active', true)->whereIn('id', $calcUnitIds)->orderBy('name')->get(['id', 'name', 'symbol'])
        ->map(fn ($u) => ['id' => $u->id, 'label' => $u->name.' ('.$u->symbol.')'])->values();
    $calcUnitsUrl = auth()->user()?->can('units.view') ? route('core.units.index') : null;
@endphp
<div x-data="{
        open: false, x: 0, y: 0, drag: null,
        qty: '1', from: '', to: '',
        units: @js($calcUnits), edges: @js($calcConversions),
        get targets() {
            if (this.from === '') return [];
            const reach = this.reachable(Number(this.from));
            return this.units.filter(u => u.id != this.from && reach[u.id] !== undefined);
        },
        get result() {
            const q = parseFloat(String(this.qty).replace(/,/g, ''));
            if (this.from === '' || this.to === '' || Number.isNaN(q)) return '';
            const f = this.factor(Number(this.from), Number(this.to));
            if (f === null) return null;
            const r = q * f;
            return (Math.round(r * 1e6) / 1e6).toLocaleString(undefined, { maximumFractionDigits: 6 });
        },
        factor(a, b) {
            if (a === b) return 1;
            return this.reachable(a)[b] ?? null;
        },
        // Every unit reachable from a through the conversions (both directions), with its factor.
        reachable(a) {
            const next = {};
            for (const [f, t, k] of this.edges) {
                const v = parseFloat(k); if (!v) continue;
                (next[f] ??= []).push([t, v]); (next[t] ??= []).push([f, 1 / v]);
            }
            const seen = { [a]: 1 }, queue = [a];
            while (queue.length) {
                const u = queue.shift();
                for (const [w, v] of next[u] ?? []) {
                    if (seen[w] !== undefined) continue;
                    seen[w] = seen[u] * v;
                    queue.push(w);
                }
            }
            return seen;
        },
        pickFrom() { if (! this.targets.some(u => u.id == this.to)) this.to = this.targets.length === 1 ? String(this.targets[0].id) : ''; },
        clear() { this.qty = ''; this.from = ''; this.to = ''; this.$refs.qty?.focus(); },
        show() { this.open = true; if (!this.x && !this.y) { this.x = Math.max(16, window.innerWidth - 380); this.y = 72; } this.$nextTick(() => this.$refs.qty?.focus()); },
        start(e) { this.drag = { dx: e.clientX - this.x, dy: e.clientY - this.y }; e.target.setPointerCapture?.(e.pointerId); },
        move(e) { if (!this.drag) return; this.x = Math.min(Math.max(0, e.clientX - this.drag.dx), window.innerWidth - 120); this.y = Math.min(Math.max(0, e.clientY - this.drag.dy), window.innerHeight - 60); },
        swap() { if (this.to === '') return; [this.from, this.to] = [this.to, this.from]; },
     }" x-on:keydown.escape.window="open = false">
    <button type="button" x-on:click="open ? open = false : show()" title="{{ __('Unit converter') }}" :aria-expanded="open"
            class="flex items-center rounded-md px-2 py-2 text-sm hover:bg-topbar-hover hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
        <x-icon name="calculator" /><span class="sr-only">{{ __('Unit converter') }}</span>
    </button>

    <div x-show="open" x-cloak role="dialog" aria-label="{{ __('Unit converter') }}"
         class="fixed z-50 w-80 rounded-lg bg-raised text-fg shadow-xl ring-1 ring-line-strong/40"
         :style="`left: ${x}px; top: ${y}px`">
        <div class="flex cursor-move select-none items-center justify-between rounded-t-lg border-b border-line bg-sunken px-3 py-2"
             x-on:pointerdown="start($event)" x-on:pointermove="move($event)" x-on:pointerup="drag = null" x-on:pointercancel="drag = null">
            <span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="calculator" class="size-4" /> {{ __('Unit converter') }}</span>
            <button type="button" x-on:pointerdown.stop x-on:click="open = false" class="rounded p-1 text-subtle hover:text-fg" aria-label="{{ __('Close') }}"><x-icon name="x" class="size-4" /></button>
        </div>
        <div class="grid gap-3 p-3 text-sm">
            <template x-if="units.length === 0">
                <p class="text-muted">{{ __('No unit conversions yet.') }}</p>
            </template>
            <div class="grid grid-cols-[1fr_auto] items-end gap-2">
                <label class="grid gap-1">
                    <span class="text-xs text-muted">{{ __('Quantity') }}</span>
                    <input x-ref="qty" type="text" inputmode="decimal" x-model="qty" class="rounded-md border-0 py-1.5 text-end ring-1 ring-line-strong bg-surface">
                </label>
                <span></span>
                <label class="grid gap-1">
                    <span class="text-xs text-muted">{{ __('From') }}</span>
                    <select x-model="from" x-on:change="pickFrom()" class="rounded-md border-0 py-1.5 ring-1 ring-line-strong bg-surface">
                        <option value="">{{ __('Choose…') }}</option>
                        <template x-for="u in units" :key="u.id"><option :value="u.id" x-text="u.label"></option></template>
                    </select>
                </label>
                <button type="button" x-on:click="swap()" class="mb-1 rounded p-1.5 text-subtle hover:bg-hover hover:text-fg" title="{{ __('Swap') }}" aria-label="{{ __('Swap units') }}"><x-icon name="arrows" class="size-4" /></button>
                <label class="grid gap-1">
                    <span class="text-xs text-muted">{{ __('To') }}</span>
                    <select x-model="to" :disabled="from === ''" class="rounded-md border-0 py-1.5 ring-1 ring-line-strong bg-surface disabled:bg-hover disabled:text-subtle">
                        <option value="" x-text="from === '' ? @js(__('Choose From first')) : @js(__('Choose…'))"></option>
                        <template x-for="u in targets" :key="u.id"><option :value="u.id" x-text="u.label" :selected="u.id == to"></option></template>
                    </select>
                </label>
            </div>
            <div class="rounded-md bg-sunken px-3 py-2">
                <template x-if="result === null"><p class="text-warning">{{ __('No conversion between these units. Add one in Settings › Units.') }}</p></template>
                <template x-if="result !== null && result !== ''"><p class="text-lg font-semibold tabular" x-text="result + ' ' + (units.find(u => u.id == to)?.label ?? '')"></p></template>
                <template x-if="result === ''"><p class="text-subtle">{{ __('Choose both units.') }}</p></template>
            </div>
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs leading-5 text-subtle">
                    <span class="block">{{ __('Unit missing?') }}</span>
                    @if ($calcUnitsUrl)
                        <a href="{{ $calcUnitsUrl }}" wire:navigate class="block text-link hover:underline">{{ __('Add a conversion in Settings › Units') }}</a>
                    @else
                        <span class="block">{{ __('Ask an administrator to add a conversion in Settings › Units.') }}</span>
                    @endif
                </p>
                <button type="button" x-on:click="clear()" class="shrink-0 rounded-md px-2 py-1 text-xs font-medium text-muted ring-1 ring-line-strong hover:bg-hover hover:text-fg">{{ __('Clear') }}</button>
            </div>
        </div>
    </div>
</div>
