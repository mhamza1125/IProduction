{{-- Default dimension values on a master record (P11); the form has dimension1_id / dimension2_id. --}}
@php($dimensionService = app(\App\Modules\Finance\Services\Dimensions::class))
@foreach ($dimensionService->active() as $slot => $dim)
    @if ($dim)
        <x-select :label="$dim->name" wire:model="dimension{{ $slot }}_id" :options="$dimensionService->options($slot)" :placeholder="__('None')" />
    @endif
@endforeach
