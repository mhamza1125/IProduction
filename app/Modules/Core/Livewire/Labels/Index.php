<?php

namespace App\Modules\Core\Livewire\Labels;

use App\Support\Barcodes\Barcodes;
use App\Support\Barcodes\Labels;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Label templates (P14): size, layout (label roll or A4 sheet), barcode type and the texts printed.
 */
#[Title('Labels')]
class Index extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $templateId = null;

    public string $name = '';

    public string $entity = 'variant';

    public string $layout = 'roll';

    public string $width_mm = '50';

    public string $height_mm = '25';

    public int $per_row = 3;

    public string $barcode = 'code128';

    /** @var list<string> */
    public array $fields = [];

    public bool $is_active = true;

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('templateId', 'name', 'entity', 'layout', 'width_mm', 'height_mm', 'per_row', 'barcode', 'fields', 'is_active');
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $t = DB::table('label_templates')->where('id', $id)->first() ?? abort(404);
        $this->resetValidation();
        $this->templateId = (int) $t->id;
        $this->name = (string) $t->name;
        $this->entity = (string) $t->entity;
        $this->layout = (string) $t->layout;
        $this->width_mm = (string) (float) $t->width_mm;
        $this->height_mm = (string) (float) $t->height_mm;
        $this->per_row = (int) $t->per_row;
        $this->barcode = (string) $t->barcode;
        $this->fields = array_values((array) json_decode((string) $t->fields, true));
        $this->is_active = (bool) $t->is_active;
        $this->showForm = true;
    }

    public function save(Labels $labels): void
    {
        $this->authorize($this->templateId ? 'labels.edit' : 'labels.create');
        $entities = $labels->entities();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'entity' => ['required', Rule::in(array_keys($entities))],
            'layout' => ['required', Rule::in(['roll', 'sheet'])],
            'width_mm' => ['required', 'numeric', 'between:10,200'],
            'height_mm' => ['required', 'numeric', 'between:10,200'],
            'per_row' => ['required', 'integer', 'between:1,8'],
            'barcode' => ['required', Rule::in(array_keys(Barcodes::TYPES))],
            'fields' => ['array'],
            'fields.*' => ['string', Rule::in(array_keys($entities[$this->entity]['fields'] ?? []))],
            'is_active' => ['boolean'],
        ]);
        $row = ['name' => $data['name'], 'entity' => $data['entity'], 'layout' => $data['layout'], 'width_mm' => $data['width_mm'], 'height_mm' => $data['height_mm'],
            'per_row' => $data['per_row'], 'barcode' => $data['barcode'], 'fields' => json_encode(array_values($data['fields'])), 'is_active' => $data['is_active'], 'updated_at' => now()];
        if ($this->templateId) {
            DB::table('label_templates')->where('id', $this->templateId)->update($row);
        } else {
            $this->templateId = (int) DB::table('label_templates')->insertGetId($row + ['created_at' => now()]);
        }
        activity('settings')->event('updated')->withProperties(['attributes' => $row])->log('Saved label template');
        $this->showForm = false;
        $this->dispatch('toast', message: __('Label template saved.'));
    }

    public function delete(int $id): void
    {
        $this->authorize('labels.delete');
        DB::table('label_templates')->where('id', $id)->delete();
        $this->dispatch('toast', message: __('Deleted.'));
    }

    public function render(Labels $labels): View
    {
        $entities = $labels->entities();

        return view('core::livewire.labels.index', [
            'templates' => DB::table('label_templates')->orderBy('entity')->orderBy('name')->get(),
            'entities' => array_map(fn ($e) => $e['label'], $entities),
            'fieldOptions' => $entities[$this->entity]['fields'] ?? [],
        ]);
    }
}
