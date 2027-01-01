<?php

namespace App\Modules\People\Livewire\Contractors;

use App\Modules\People\Models\Contractor;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Contractors')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: 'active')]
    public string $status = 'active';

    #[Url]
    public string $kind = '';

    protected function sortable(): array
    {
        return ['code', 'name', 'created_at'];
    }

    /** @return Builder<Contractor> */
    private function query(): Builder
    {
        return $this->applyDateRange($this->applySearch(Contractor::query(), ['code', 'name', 'contact_person', 'phone', 'tax_ids', 'work_types'])
            ->when($this->status !== '', fn ($q) => $q->where('is_active', $this->status === 'active'))
            ->when(isset(Contractor::KINDS[$this->kind]), fn ($q) => $q->where('kind', $this->kind)), 'created_at');
    }

    protected function exportPermission(): string
    {
        return 'contractors.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('code');
    }

    protected function exportColumns(): array
    {
        $columns = [
            'Code' => 'code', 'Name' => 'name', 'Contact person' => 'contact_person',
            'Phone' => 'phone', 'Address' => 'address',
            'Kind' => fn (Contractor $c) => Contractor::KINDS[$c->kind] ?? $c->kind,
            'Work types' => fn (Contractor $c) => implode(', ', $c->work_types ?? []),
            'Active' => fn (Contractor $c) => $c->is_active ? 'Yes' : 'No',
        ];
        // One column per tax or identity number of the country pack.
        foreach (regional()->pack()->taxIdFields('contractor') as $field) {
            $columns[$field->label] = fn (Contractor $c) => $c->tax_ids[$field->key] ?? null;
        }

        return $columns;
    }

    public function render(): View
    {
        return view('people::livewire.contractors.index', [
            'contractors' => $this->applySorting($this->query(), 'code')->paginate($this->perPage),
        ]);
    }
}
