<?php

namespace App\Modules\Purchasing\Livewire\Inspections;

use App\Modules\Core\Models\Lookup;
use App\Modules\Inventory\Models\Location;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Services\QualityInspections;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Quality inspections of received goods (X5): pending ones first, and the setup. */
#[Title('Quality inspections')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: 'pending')]
    public string $status = 'pending';

    /** @var list<int|string> */
    public array $categories = [];

    public ?int $location_id = null;

    public bool $showSetup = false;

    public function mount(QualityInspections $inspections): void
    {
        $this->categories = $inspections->categories();
        $this->location_id = $inspections->location();
    }

    protected function sortable(): array
    {
        return ['created_at', 'inspected_on', 'quantity'];
    }

    /** @return Builder<QualityInspection> */
    private function query(): Builder
    {
        $query = QualityInspection::query()->with(['receipt', 'vendor', 'variant.item', 'inspector', 'location'])
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status));
        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($q) => $q->whereHas('receipt', fn ($r) => $r->where('number', 'like', $like))
                ->orWhereHas('vendor', fn ($v) => $v->where('name', 'like', $like))->orWhereHas('variant', fn ($v) => $v->where('sku', 'like', $like)));
        }

        return $this->applyDateRange($query, 'created_at');
    }

    public function saveSetup(QualityInspections $inspections): void
    {
        $this->authorize('quality_inspections.edit');
        $this->validate(['categories' => ['array'], 'categories.*' => ['integer'], 'location_id' => ['nullable', 'integer']]);
        try {
            $inspections->configure(array_map('intval', $this->categories), $this->location_id ?: null);
        } catch (DocumentException $e) {
            $this->addError('location_id', $e->getMessage());

            return;
        }
        activity('settings')->event('updated')->withProperties(['inspection_categories' => $this->categories, 'inspection_location_id' => $this->location_id])->log('Changed quality inspection settings');
        $this->showSetup = false;
        $this->dispatch('toast', message: __('Inspection settings saved.'));
    }

    protected function exportPermission(): string
    {
        return 'quality_inspections.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('id');
    }

    protected function exportColumns(): array
    {
        return ['Receipt' => fn (QualityInspection $i) => $i->receipt->number, 'Received' => fn (QualityInspection $i) => Format::date($i->receipt->receipt_date),
            'Vendor' => fn (QualityInspection $i) => $i->vendor->name, 'Item' => fn (QualityInspection $i) => $i->variant->sku, 'Quantity' => 'quantity',
            'Status' => 'status', 'Inspected' => fn (QualityInspection $i) => $i->inspected_on ? Format::date($i->inspected_on) : '',
            'Inspector' => fn (QualityInspection $i) => $i->inspector?->name, 'Sample' => 'sample_size', 'Accepted' => 'accepted_qty', 'Rejected' => 'rejected_qty'];
    }

    public function render(): View
    {
        return view('purchasing::livewire.inspections.index', [
            'inspections' => $this->applySorting($this->query(), 'created_at', 'asc')->orderBy('id')->paginate($this->perPage),
            'categoryOptions' => Lookup::query()->where('type', 'item_category')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'locations' => Location::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
