@props(['entity', 'model'])
@foreach (app(\App\Modules\Core\Services\CustomFields::class)->listFields($entity) as $f)
    <x-table.td>{{ app(\App\Modules\Core\Services\CustomFields::class)->display($model, $f) }}</x-table.td>
@endforeach
