<?php

namespace App\Support\Livewire;

use App\Modules\Core\Services\CustomFields;
use Illuminate\Database\Eloquent\Model;

/**
 * Custom field inputs on a form (Y1). The component defines customFieldEntity(),
 * calls mountCustomFields() in mount, validateCustomFields() with its own
 * validation and saveCustomFields($record) after saving; the view renders
 * <x-custom-fields.inputs :entity="...">.
 */
trait WithCustomFields
{
    /** @var array<string, mixed> custom field key => value */
    public array $custom = [];

    abstract public function customFieldEntity(): string;

    protected function mountCustomFields(?Model $record): void
    {
        $this->custom = app(CustomFields::class)->formValues($this->customFieldEntity(), $record);
    }

    /** @return array<string, mixed> the validated values */
    protected function validateCustomFields(): array
    {
        $fields = app(CustomFields::class);
        $rules = $fields->rules($this->customFieldEntity());
        if ($rules === []) {
            return [];
        }

        return $this->validate($rules, [], $fields->attributeNames($this->customFieldEntity()))['custom'] ?? [];
    }

    protected function saveCustomFields(Model $record): void
    {
        app(CustomFields::class)->save($record, $this->custom);
    }
}
