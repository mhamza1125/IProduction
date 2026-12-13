<?php

namespace App\Modules\People\Livewire\Vendors;

use App\Modules\People\Models\Vendor;
use App\Support\Livewire\HasCustomFieldList;
use App\Support\Livewire\WithCustomFieldFilters;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Vendors')]
class Index extends Component implements HasCustomFieldList
{
    use WithCustomFieldFilters, WithDataTable, WithExport;

    #[Url(except: 'active')]
    public string $status = 'active';

    protected function sortable(): array
    {
        return ['code', 'name', 'created_at'];
    }

    public function customFieldEntity(): string
    {
        return 'vendor';
    }

    /** @return Builder<Vendor> */
    private function query(): Builder
    {
        return $this->applyCustomFieldFilters($this->applyDateRange($this->applySearch(Vendor::query(), ['code', 'name', 'contact_person', 'phone', 'email', 'tax_ids'])
            ->when($this->status !== '', fn ($q) => $q->where('is_active', $this->status === 'active')), 'created_at'));
    }

    protected function exportPermission(): string
    {
        return 'vendors.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('code');
    }

    protected function exportColumns(): array
    {
        $columns = [
            'Code' => 'code', 'Name' => 'name', 'Contact person' => 'contact_person', 'Phone' => 'phone',
            'Email' => 'email', 'Address' => 'address', 'Payment terms' => 'payment_terms',
            'Over-receipt %' => 'over_receipt_percent', 'Active' => fn (Vendor $v) => $v->is_active ? 'Yes' : 'No',
        ];
        // One column per tax or identity number of the country pack.
        foreach (regional()->pack()->taxIdFields('vendor') as $field) {
            $columns[$field->label] = fn (Vendor $m) => $m->tax_ids[$field->key] ?? null;
        }

        return $columns;
    }

    public function render(): View
    {
        return view('people::livewire.vendors.index', [
            'vendors' => $this->applySorting($this->query(), 'code')->paginate($this->perPage),
        ]);
    }
}
