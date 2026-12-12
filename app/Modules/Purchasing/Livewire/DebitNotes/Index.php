<?php

namespace App\Modules\Purchasing\Livewire\DebitNotes;

use App\Modules\Purchasing\Models\DebitNote;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Debit notes')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: '')]
    public string $status = '';

    protected function sortable(): array
    {
        return ['number', 'note_date', 'total'];
    }

    /** @return Builder<DebitNote> */
    private function query(): Builder
    {
        $query = DebitNote::query()->with(['vendor', 'bill'])->when($this->status !== '', fn ($q) => $q->where('status', $this->status));
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('reason', 'like', $like)->orWhereHas('vendor', fn ($v) => $v->where('name', 'like', $like)));
        }

        return $this->applyDateRange($query, 'note_date');
    }

    protected function exportPermission(): string
    {
        return 'debit_notes.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('number');
    }

    protected function exportColumns(): array
    {
        return ['Number' => 'number', 'Vendor' => fn (DebitNote $n) => $n->vendor->name, 'Date' => fn (DebitNote $n) => Format::date($n->note_date),
            'Bill' => fn (DebitNote $n) => $n->bill?->number, 'Reason' => 'reason', 'Total' => 'total', 'Applied' => 'applied_amount', 'Refunded' => 'refunded_amount', 'Status' => 'status'];
    }

    public function render(): View
    {
        return view('purchasing::livewire.debit-notes.index', [
            'notes' => $this->applySorting($this->query(), 'note_date', 'desc')->orderByDesc('id')->paginate($this->perPage),
        ]);
    }
}
