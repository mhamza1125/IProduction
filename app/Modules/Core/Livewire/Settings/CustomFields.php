<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\CustomFieldValue;
use App\Modules\Core\Services\CustomFields as Fields;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Custom field definitions per entity (Y1). */
#[Title('Custom fields')]
class CustomFields extends Component
{
    #[Url]
    public string $entity = 'item';

    public bool $showForm = false;

    #[Locked]
    public ?int $fieldId = null;

    /** @var array<string, mixed> */
    public array $field = [];

    public string $optionsText = '';

    public function mount(Fields $fields): void
    {
        if (! array_key_exists($this->entity, $fields->entities())) {
            $this->entity = (string) array_key_first($fields->entities());
        }
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->fieldId = null;
        $this->field = ['key' => '', 'label' => '', 'type' => 'text', 'is_required' => false, 'default_value' => '', 'help' => '',
            'sort_order' => (int) CustomField::query()->where('entity', $this->entity)->max('sort_order') + 10, 'is_active' => true, 'show_in_list' => false, 'permission' => ''];
        $this->optionsText = '';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $f = CustomField::query()->findOrFail($id);
        $this->resetValidation();
        $this->fieldId = $f->id;
        $this->entity = $f->entity;
        $this->field = $f->only(['key', 'label', 'type', 'is_required', 'help', 'sort_order', 'is_active', 'show_in_list']) + ['default_value' => (string) $f->default_value, 'permission' => (string) $f->permission];
        $this->field['help'] = (string) $this->field['help'];
        $this->optionsText = implode("\n", $f->options ?? []);
        $this->showForm = true;
    }

    public function save(Fields $fields): void
    {
        $this->authorize('custom_fields.edit');
        abort_unless(array_key_exists($this->entity, $fields->entities()), 404);
        $existing = $this->fieldId ? CustomField::query()->findOrFail($this->fieldId) : null;
        $data = $this->validate([
            'field.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('custom_fields', 'key')->where('entity', $this->entity)->ignore($this->fieldId)],
            'field.label' => ['required', 'string', 'max:100'],
            'field.type' => ['required', Rule::in(array_keys(CustomField::TYPES))],
            'field.is_required' => ['boolean'],
            'field.default_value' => ['nullable', 'string', 'max:255'],
            'field.help' => ['nullable', 'string', 'max:255'],
            'field.sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'field.is_active' => ['boolean'],
            'field.show_in_list' => ['boolean'],
            'field.permission' => ['nullable', Rule::in(array_keys(CustomField::PERMISSIONS))],
            'optionsText' => ['nullable', 'string', 'max:5000'],
        ], ['field.key.regex' => __('Lower-case letters, numbers and underscores, starting with a letter.')], ['field.key' => 'key', 'field.label' => 'label'])['field'];
        $options = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim(str_replace('|', '/', $o)), 0, 100), preg_split('/\R/', $this->optionsText) ?: []), fn ($o) => $o !== '')));
        if (in_array($data['type'], ['choice', 'multi_choice'], true) && $options === []) {
            $this->addError('optionsText', __('List the choices, one per line.'));

            return;
        }
        // The key and type cannot change once values exist: stored values would no longer match.
        if ($existing && ($existing->key !== $data['key'] || $existing->type !== $data['type'])
            && CustomFieldValue::query()->where('custom_field_id', $existing->id)->exists()) {
            $this->addError('field.type', __('This field has values: its key and type can no longer change. Add a new field instead.'));

            return;
        }
        $values = ['entity' => $this->entity, 'key' => $data['key'], 'label' => trim($data['label']), 'type' => $data['type'],
            'options' => in_array($data['type'], ['choice', 'multi_choice'], true) ? $options : null,
            'is_required' => (bool) $data['is_required'], 'default_value' => trim((string) $data['default_value']) ?: null, 'help' => trim((string) $data['help']) ?: null,
            'sort_order' => (int) $data['sort_order'], 'is_active' => (bool) $data['is_active'], 'show_in_list' => (bool) $data['show_in_list'],
            'permission' => $data['permission'] ?: null];
        ($existing ?? new CustomField)->fill($values)->save();
        $fields->forget();
        $this->showForm = false;
        $this->dispatch('toast', message: __('Field saved.'));
    }

    public function render(Fields $fields): View
    {
        return view('core::livewire.settings.custom-fields', [
            'entities' => $fields->entities(),
            'list' => CustomField::query()->where('entity', $this->entity)->orderBy('sort_order')->orderBy('label')->get(),
            'types' => CustomField::TYPES,
            'permissions' => CustomField::PERMISSIONS,
        ]);
    }
}
