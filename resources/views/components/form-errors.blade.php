{{--
    Summary of everything that stopped a form from saving, at the top of the form.
    Field components show their own message too; this catches the rest (line-item
    grids, checks made when saving) so a save is never refused without a visible reason.
    <x-form-errors />
    On a screen with several forms, pass each one's fields: <x-form-errors :for="['quantity', 'lines']" />
--}}
@props(['for' => null])
@php
    $bag = $for === null ? $errors : new \Illuminate\Support\MessageBag(collect($errors->getMessages())
        ->filter(fn ($m, $key) => collect($for)->contains(fn ($f) => $key === $f || str_starts_with($key, $f.'.')))->all());
@endphp
@if ($bag->any())
    @php
        // "lines.2.quantity" -> "quantity (line 3)"
        $messages = collect($bag->all())->unique()->map(fn (string $m) => preg_replace_callback(
            '/\b([a-z_]+)\.(\d+)\.([a-z_]+)\b/',
            fn ($x) => str_replace('_', ' ', $x[3]).' (line '.((int) $x[2] + 1).')',
            $m,
        ));
    @endphp
    <div role="alert" aria-live="assertive" {{ $attributes->merge(['class' => 'mb-4 rounded-md border border-danger/40 bg-surface px-4 py-3 text-sm']) }}>
        <p class="font-medium text-danger">{{ $messages->count() === 1 ? 'This could not be saved:' : 'This could not be saved. Please check:' }}</p>
        <ul class="mt-1 list-disc space-y-0.5 ps-5 text-fg">
            @foreach ($messages->take(12) as $message)
                <li>{{ $message }}</li>
            @endforeach
            @if ($messages->count() > 12)
                <li class="text-muted">{{ __('and') }} {{ $messages->count() - 12 }} {{ __('more.') }}</li>
            @endif
        </ul>
    </div>
@endif
