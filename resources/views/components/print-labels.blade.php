{{-- <x-print-labels entity="variant" :ids="[1, 2]" /> : link to print labels with the entity's first active template. --}}
@props(['entity', 'ids' => []])
@php($template = app(\App\Support\Barcodes\Labels::class)->defaultTemplate($entity))
@if ($template && $ids !== [] && auth()->user()?->can('labels.print'))
    <a href="{{ route('core.labels.print', ['template' => $template, 'ids' => implode(',', $ids), 'pdf' => 1]) }}" target="_blank" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-md px-3.5 py-2 text-sm font-medium text-muted hover:bg-hover']) }}><x-icon name="tag" class="size-4" /> {{ __('Labels') }}</a>
@endif
