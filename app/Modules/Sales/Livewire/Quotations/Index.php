<?php

namespace App\Modules\Sales\Livewire\Quotations;

use App\Modules\Sales\Models\Quotation;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Quotations')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: '')]
    public string $status = '';

    protected function sortable(): array
    {
        return ['number', 'quote_date', 'valid_until', 'total'];
    }

    /** @return Builder<Quotation> */
    private function query(): Builder
    {
        $query = Quotation::query()->with('customer')->when($this->status !== '', fn ($q) => $q->where('status', $this->status));
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('number', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)));
        }

        return $this->applyDateRange($query, 'quote_date');
    }

    protected function exportPermission(): string
    {
        return 'quotations.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('number')->orderBy('revision');
    }

    protected function exportColumns(): array
    {
        return ['Number' => fn (Quotation $q) => $q->label(), 'Customer' => fn (Quotation $q) => $q->customer->name, 'Date' => fn (Quotation $q) => Format::date($q->quote_date),
            'Valid until' => fn (Quotation $q) => Format::date($q->valid_until), 'Currency' => 'currency_code', 'Total' => 'total', 'Status' => 'status'];
    }

    public function render(): View
    {
        return view('sales::livewire.quotations.index', [
            'quotes' => $this->applySorting($this->query(), 'quote_date', 'desc')->orderByDesc('id')->paginate($this->perPage),
        ]);
    }
}
