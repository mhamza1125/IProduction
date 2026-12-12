<?php

namespace App\Modules\Sales\Livewire\Orders;

use App\Modules\Inventory\Models\Reservation;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Models\SupplyAllocation;
use App\Modules\Sales\Services\CreditControl;
use App\Modules\Sales\Services\Planning;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Decimal;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public SalesOrder $order;

    public string $reason = '';

    public function mount(SalesOrder $order): void
    {
        $this->order = $order;
    }

    private function run(callable $action, string $message): void
    {
        try {
            $action();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->reason = '';
        $this->order->refresh();
        $this->dispatch('toast', message: $message);
    }

    public function approve(DocumentWorkflow $workflow, CreditControl $credit): void
    {
        $this->authorize(app(ApprovalLimits::class)->permissionFor($this->order));
        $this->run(fn () => $workflow->approve($this->order), 'Approved.');
        // Warn mode: approved, but say why the customer is on credit hold.
        foreach ($credit->warnings as $warning) {
            $this->dispatch('toast', type: 'warning', message: $warning);
        }
        $credit->warnings = [];
    }

    /** Approves for a customer on credit hold (override mode), with a reason (logged). */
    public function approveWithCreditOverride(DocumentWorkflow $workflow, CreditControl $credit): void
    {
        $this->authorize(app(ApprovalLimits::class)->permissionFor($this->order));
        $this->authorize('credit.override');
        $this->validate(['reason' => ['required', 'string', 'max:500']]);
        $reason = $this->reason;
        $this->run(fn () => $credit->withOverride($reason, fn () => $workflow->approve($this->order)), 'Approved with a credit override.');
    }

    public function returnToDraft(DocumentWorkflow $workflow): void
    {
        $this->authorize('sales_orders.approve');
        $this->run(fn () => $workflow->returnToDraft($this->order, $this->reason), 'Returned to draft.');
    }

    public function cancel(SalesOrders $orders): void
    {
        $this->authorize('sales_orders.cancel');
        $this->run(fn () => $orders->cancel($this->order, $this->reason), 'Cancelled. Reservations released.');
    }

    public function close(SalesOrders $orders): void
    {
        $this->authorize('sales_orders.cancel');
        $this->run(fn () => $orders->close($this->order, $this->reason), 'Remaining quantity closed. Reservations released.');
    }

    public function delete(): void
    {
        $this->authorize('sales_orders.delete');
        abort_unless($this->order->isDraft(), 403);
        $this->order->lines()->delete();
        $this->order->delete();
        session()->flash('toast', __('Draft deleted.'));
        $this->redirectRoute('sales.orders.index', navigate: true);
    }

    public function render(Planning $planning): View
    {
        $lines = $this->order->lines()->with(['variant.item.stockUnit'])->get();
        $pictures = $this->order->isOpen() ? $lines->mapWithKeys(fn ($l) => [$l->id => $planning->picture($l)]) : collect();

        return view('sales::livewire.orders.show', [
            'lines' => $lines,
            'pictures' => $pictures,
            'reserved' => Reservation::query()->where('demand_type', (new SalesOrderLine)->getMorphClass())
                ->whereIn('demand_id', $lines->pluck('id'))->where('status', 'active')
                ->get()->groupBy('demand_id')->map(fn ($rs) => Decimal::sum($rs->map->open(), 4)),
            'linked' => SupplyAllocation::query()->whereIn('sales_order_line_id', $lines->pluck('id'))->with('supply')->get(),
            'credit' => $this->order->isCancelled() ? null : app(CreditControl::class)->status($this->order->customer, $this->order->isDraft() ? (string) $this->order->total : '0', $this->order->isDraft() ? $this->order->id : null),
            'creditMode' => app(CreditControl::class)->mode(),
        ])->title($this->order->number);
    }
}
