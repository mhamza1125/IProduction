<?php

namespace App\Modules\Purchasing\Livewire\Requisitions;

use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\PurchaseRequisitionLine;
use App\Modules\Purchasing\Services\PurchaseRequisitions;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Orders approved requisition lines (X4): pick lines, a vendor and rate for
 * each, and one draft purchase order is made per vendor.
 */
#[Title('Order approved items')]
class Order extends Component
{
    #[Locked]
    public ?int $requisition = null;

    public string $order_date = '';

    /** @var array<int|string, array{pick?: bool, vendor_id?: int|string|null, quantity?: string|null, rate?: string|null}> keyed by requisition line id */
    public array $rows = [];

    public function mount(): void
    {
        $this->requisition = request()->integer('requisition') ?: null;
        $this->order_date = now()->format('Y-m-d');
        foreach ($this->openLines() as $line) {
            $this->rows[$line->id] = [
                'pick' => $this->requisition !== null, 'vendor_id' => $line->preferred_vendor_id,
                'quantity' => Decimal::round($line->remaining(), 4),
                'rate' => auth()->user()?->can('cost.view') ? Decimal::round($line->estimated_rate ?? $line->variant->purchaseCost(), 4) : '',
            ];
        }
    }

    /** @return Collection<int, PurchaseRequisitionLine> */
    private function openLines(): Collection
    {
        return app(PurchaseRequisitions::class)->openLines()
            ->when($this->requisition, fn ($q) => $q->where('purchase_requisition_id', $this->requisition))
            ->with(['requisition.creator', 'variant.item', 'unit'])->orderBy('purchase_requisition_id')->orderBy('sort_order')->limit(500)->get();
    }

    public function createOrders(PurchaseRequisitions $requisitions): void
    {
        $this->authorize('purchase_orders.create');
        $this->authorize('purchase_requisitions.view');
        $this->validate([
            'order_date' => ['required', 'date_format:Y-m-d'],
            'rows' => ['array'],
            'rows.*.pick' => ['boolean'],
            'rows.*.vendor_id' => ['nullable', 'integer'],
            'rows.*.quantity' => ['nullable', 'numeric', 'max:99999999999999', 'decimal:0,4'],
            'rows.*.rate' => ['nullable', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
        ]);
        $picks = [];
        $open = $this->openLines()->keyBy('id');
        foreach ($this->rows as $lineId => $row) {
            if (! ($row['pick'] ?? false) || ! $open->has($lineId)) {
                continue;
            }
            foreach (['vendor_id' => __('Choose a vendor.'), 'quantity' => __('Enter the quantity.'), 'rate' => __('Enter the rate.')] as $field => $message) {
                if (($row[$field] ?? '') === '' || ($row[$field] ?? null) === null) {
                    $this->addError("rows.$lineId.$field", $message);
                }
            }
            $picks[] = ['line_id' => (int) $lineId, 'vendor_id' => (int) ($row['vendor_id'] ?? 0), 'quantity' => (string) ($row['quantity'] ?? '0'), 'rate' => (string) ($row['rate'] ?? '0')];
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        try {
            $orders = $requisitions->convert($picks, $this->order_date);
        } catch (DocumentException $e) {
            $this->addError('rows', $e->getMessage());

            return;
        }
        session()->flash('toast', __('Draft purchase orders made: :numbers', ['numbers' => $orders->pluck('number')->implode(', ')]));
        $this->redirectRoute($orders->count() === 1 ? 'purchasing.orders.show' : 'purchasing.orders.index', $orders->count() === 1 ? $orders->first() : [], navigate: true);
    }

    public function render(): View
    {
        return view('purchasing::livewire.requisitions.order', [
            'lines' => $this->openLines(),
            'vendors' => Vendor::query()->active()->orderBy('name')->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()]),
        ]);
    }
}
