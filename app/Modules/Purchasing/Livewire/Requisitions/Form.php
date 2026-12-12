<?php

namespace App\Modules\Purchasing\Livewire\Requisitions;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Unit;
use App\Modules\People\Models\Vendor;
use App\Modules\Production\Models\Ptc;
use App\Modules\Purchasing\Models\PurchaseRequisition;
use App\Modules\Purchasing\Services\PurchaseRequisitions;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** New or draft purchase requisition (X4). */
class Form extends Component
{
    #[Locked]
    public ?PurchaseRequisition $requisition = null;

    public string $requisition_date = '';

    public ?string $required_date = null;

    public ?int $department_id = null;

    public ?int $sales_order_id = null;

    public ?int $ptc_id = null;

    public string $reason = '';

    /** @var list<array{item_variant_id?: int|string|null, description?: string|null, quantity?: string|null, unit_id?: int|string|null, estimated_rate?: string|null, required_date?: string|null, preferred_vendor_id?: int|string|null}> */
    public array $lines = [];

    public function mount(?PurchaseRequisition $requisition = null): void
    {
        if ($requisition?->exists) {
            abort_unless($requisition->isDraft(), 403);
            $this->requisition = $requisition;
            $this->requisition_date = $requisition->requisition_date->format('Y-m-d');
            $this->required_date = $requisition->required_date?->format('Y-m-d');
            $this->department_id = $requisition->department_id;
            $this->sales_order_id = $requisition->sales_order_id;
            $this->ptc_id = $requisition->ptc_id;
            $this->reason = $requisition->reason;
            $this->lines = $requisition->lines()->get()->map(fn ($l) => [
                'item_variant_id' => $l->item_variant_id, 'description' => (string) $l->description, 'quantity' => Decimal::round($l->quantity, 4),
                'unit_id' => $l->unit_id, 'estimated_rate' => $l->estimated_rate === null ? '' : Decimal::round($l->estimated_rate, 4),
                'required_date' => $l->required_date?->format('Y-m-d'), 'preferred_vendor_id' => $l->preferred_vendor_id,
            ])->all();
        } else {
            $this->requisition_date = now()->format('Y-m-d');
            $this->addLine();
        }
    }

    public function addLine(): void
    {
        $this->lines[] = ['item_variant_id' => null, 'description' => '', 'quantity' => '', 'unit_id' => null, 'estimated_rate' => '', 'required_date' => null, 'preferred_vendor_id' => null];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    /** Defaults the unit to the item's purchase unit when an item is picked. */
    public function updatedLines(mixed $value, ?string $key = null): void
    {
        if ($key !== null && str_ends_with($key, '.item_variant_id') && $value) {
            $i = (int) explode('.', $key)[0];
            $variant = ItemVariant::query()->with('item')->find((int) $value);
            if ($variant && isset($this->lines[$i])) {
                $this->lines[$i]['unit_id'] = $variant->item->purchase_unit_id ?? $variant->item->stock_unit_id;
            }
        }
    }

    public function save(PurchaseRequisitions $requisitions): void
    {
        $this->authorize($this->requisition ? 'purchase_requisitions.edit' : 'purchase_requisitions.create');
        $data = $this->validate([
            'requisition_date' => ['required', 'date_format:Y-m-d'],
            'required_date' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', Rule::exists('lookups', 'id')->where('type', 'department')->whereNull('deleted_at')],
            'sales_order_id' => ['nullable', Rule::exists('sales_orders', 'id')],
            'ptc_id' => ['nullable', Rule::exists('ptcs', 'id')],
            'reason' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_variant_id' => ['required', Rule::exists('item_variants', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999999', 'decimal:0,4'],
            'lines.*.unit_id' => ['required', Rule::exists('units', 'id')],
            'lines.*.estimated_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'lines.*.required_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.preferred_vendor_id' => ['nullable', Rule::exists('vendors', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ], [], ['lines.*.item_variant_id' => 'item', 'lines.*.quantity' => 'quantity', 'lines.*.unit_id' => 'unit', 'lines.*.estimated_rate' => 'estimated rate']);

        foreach ($data['lines'] as $i => $line) {
            if (! ItemVariant::query()->with('item')->find($line['item_variant_id'])?->item->can_buy) {
                $this->addError("lines.$i.item_variant_id", __('This item is not marked "can be bought".'));

                return;
            }
        }
        // Estimated rates are cost data: kept only from people who may see costs.
        if (! auth()->user()?->can('cost.view')) {
            $data['lines'] = array_map(fn ($l) => array_merge($l, ['estimated_rate' => null]), $data['lines']);
        }

        try {
            $requisition = $requisitions->saveDraft($this->requisition, [
                'requisition_date' => $data['requisition_date'], 'required_date' => $data['required_date'] ?: null,
                'department_id' => $data['department_id'] ?: null, 'sales_order_id' => $data['sales_order_id'] ?: null,
                'ptc_id' => $data['ptc_id'] ?: null, 'reason' => trim($data['reason']),
            ], array_values($data['lines']));
        } catch (DocumentException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }

        session()->flash('toast', __(':number saved.', ['number' => $requisition->number]));
        $this->redirectRoute('purchasing.requisitions.show', $requisition, navigate: true);
    }

    public function render(): View
    {
        return view('purchasing::livewire.requisitions.form', [
            'variants' => ItemVariant::query()->active()->whereHas('item', fn ($i) => $i->where('can_buy', true))->with('item')->get()->sortBy('sku'),
            'units' => Unit::query()->active()->orderBy('name')->pluck('symbol', 'id'),
            'vendors' => Vendor::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]),
            'departments' => Lookup::query()->where('type', 'department')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'orders' => SalesOrder::query()->whereIn('status', SalesOrder::OPEN)->orderByDesc('id')->limit(300)->pluck('number', 'id'),
            'ptcs' => Ptc::query()->whereIn('status', [...Ptc::ACTIVE, 'on_hold'])->orderByDesc('id')->limit(300)->pluck('number', 'id'),
            'canCost' => auth()->user()?->can('cost.view') ?? false,
        ])->title($this->requisition ? __('Edit :number', ['number' => $this->requisition->number]) : __('New requisition'));
    }
}
