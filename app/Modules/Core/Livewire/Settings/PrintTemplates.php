<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\PrintTemplate;
use App\Support\Documents\DocumentException;
use App\Support\Printing\Templates\PrintTemplates as Templates;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Print template designer (Y2): settings as data, with a live preview on sample data. */
#[Title('Print templates')]
class PrintTemplates extends Component
{
    use WithFileUploads;

    #[Url]
    public string $type = '';

    #[Locked]
    public ?int $templateId = null;

    public bool $editing = false;

    public string $name = '';

    public bool $isDefault = false;

    /** @var array<string, mixed> */
    public array $settings = [];

    public string $signaturesText = '';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public function mount(Templates $templates): void
    {
        $this->ensureType($templates);
    }

    /** Falls back to the first document type when the chosen one is unknown (e.g. a cleared field). */
    private function ensureType(Templates $templates): void
    {
        if (! $templates->has($this->type)) {
            $this->type = (string) array_key_first($templates->types());
        }
    }

    public function create(Templates $templates): void
    {
        $this->authorize('print_templates.edit');
        $this->ensureType($templates);
        $this->templateId = null;
        $this->name = '';
        $this->isDefault = $templates->templates($this->type)->isEmpty();
        $this->load($templates->defaults($templates->type($this->type)));
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $t = PrintTemplate::query()->findOrFail($id);
        $this->type = $t->type;
        $this->templateId = $t->id;
        $this->name = $t->name;
        $this->isDefault = $t->is_default;
        $this->load(app(Templates::class)->normalise(app(Templates::class)->type($t->type), $t->settings));
        $this->editing = true;
    }

    /** @param  array<string, mixed>  $settings */
    private function load(array $settings): void
    {
        $this->resetValidation();
        $this->settings = $settings;
        $this->signaturesText = implode("\n", $settings['signatures']);
    }

    /** Moves a line column up or down in the chosen order. */
    public function moveColumn(string $key, int $by): void
    {
        $cols = array_values($this->settings['columns'] ?? []);
        $i = array_search($key, $cols, true);
        if ($i !== false && isset($cols[$i + $by])) {
            [$cols[$i], $cols[$i + $by]] = [$cols[$i + $by], $cols[$i]];
            $this->settings['columns'] = $cols;
        }
    }

    /** @return array<string, mixed> */
    private function current(): array
    {
        return ['signatures' => preg_split('/\R/', $this->signaturesText) ?: []] + $this->settings;
    }

    public function save(Templates $templates): void
    {
        $this->authorize('print_templates.edit');
        $this->validate(['name' => ['required', 'string', 'max:100'], 'signaturesText' => ['nullable', 'string', 'max:500'],
            'settings.font_size' => ['required', 'integer', 'min:7', 'max:14'], 'settings.header_text' => ['nullable', 'string', 'max:500'],
            'settings.footer_text' => ['nullable', 'string', 'max:500'], 'settings.terms' => ['nullable', 'string', 'max:3000']], [], ['settings.font_size' => 'font size']);
        $this->ensureType($templates);
        try {
            $t = $templates->save($this->templateId ? PrintTemplate::query()->findOrFail($this->templateId) : null, $this->type, $this->name, $this->current(), $this->isDefault);
        } catch (DocumentException $e) {
            $this->addError('name', $e->getMessage());

            return;
        }
        $this->templateId = $t->id;
        $this->editing = false;
        $this->dispatch('toast', message: __('Template saved.'));
    }

    public function remove(int $id): void
    {
        $this->authorize('print_templates.edit');
        PrintTemplate::query()->findOrFail($id)->delete();
        $this->dispatch('toast', message: __('Template deleted.'));
    }

    public function importFile(Templates $templates): void
    {
        $this->authorize('print_templates.edit');
        $this->validate(['file' => ['required', 'file', 'max:256', 'mimetypes:application/json,text/plain']]);
        try {
            $t = $templates->import((string) file_get_contents($this->file->getRealPath()));
        } catch (DocumentException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->file = null;
        $this->type = $t->type;
        $this->dispatch('toast', message: __('Template imported.'));
    }

    public function render(Templates $templates): View
    {
        $this->ensureType($templates);
        $type = $templates->type($this->type);
        $entity = match ($this->type) {
            'invoice' => 'invoice', 'proforma' => 'sales_order', 'purchase_order' => 'purchase_order', 'delivery' => 'delivery', default => null,
        };

        return view('core::livewire.settings.print-templates', [
            'types' => array_map(fn ($t) => $t->label(), $templates->types()),
            'list' => $templates->templates($this->type),
            'fieldOptions' => $type->fields(),
            'columnOptions' => $type->columns(),
            'customOptions' => $entity ? CustomField::query()->where('entity', $entity)->where('is_active', true)->orderBy('sort_order')->pluck('label', 'key')->all() : [],
            'previewUrl' => $this->editing ? route('core.print-templates.preview', ['type' => $this->type, 's' => base64_encode((string) json_encode($this->current()))]) : null,
            'papers' => Templates::PAPERS, 'logos' => Templates::LOGO,
        ]);
    }
}
