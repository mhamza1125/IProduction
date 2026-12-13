@props(['entity'])
@foreach (app(\App\Modules\Core\Services\CustomFields::class)->listFields($entity) as $f)
    <x-table.th>{{ $f->label }}</x-table.th>
@endforeach
