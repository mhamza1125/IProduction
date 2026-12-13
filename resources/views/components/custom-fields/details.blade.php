{{-- Custom field values on a detail view (Y1). --}}
@props(['model'])
@foreach (app(\App\Modules\Core\Services\CustomFields::class)->displayAll($model) as $label => $value)
    <x-people::detail :label="$label" :value="$value === '' ? null : $value" />
@endforeach
