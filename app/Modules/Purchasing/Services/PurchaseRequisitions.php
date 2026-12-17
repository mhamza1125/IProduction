<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\UnitConverter;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequisition;
use App\Modules\Purchasing\Models\PurchaseRequisitionLine;
use App\Support\Database\Atomic;
use App\Support\Decimal;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentStatus;
use App\Support\Documents\SeparationOfDuties;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Purchase requisitions (X4): save drafts, reject, close, convert approved
 * lines into purchase orders grouped by vendor, and keep the ordered
 * quantities and status in step with the purchase order lines.
 *
 * Conversion takes a vendor and rate per line, so a later quotation step can
 * choose them without changing this class.
 */
class PurchaseRequisitions
{
    public function __construct(
        private readonly DocumentNumber $numbers,
        private readonly UnitConverter $units,
    ) {}

    /**
     * @param  array<string, mixed>  $header  requisition_date, required_date, department_id, sales_order_id, ptc_id, reason
     * @param  list<array<string, mixed>>  $lines  item_variant_id, description, quantity, unit_id, estimated_rate, required_date, preferred_vendor_id
     */
    public function saveDraft(?PurchaseRequisition $requisition, array $header, array $lines): PurchaseRequisition
    {
        if ($requisition && ! $requisition->isDraft()) {
            throw new DocumentException("{$requisition->number} is not a draft.");
        }
        if ($lines === []) {
            throw new DocumentException('Add at least one item.');
        }

        return Atomic::save(function () use ($requisition, $header, $lines) {
            $requisition ??= new PurchaseRequisition([
                'number' => $this->numbers->next('purchase_requisition', Carbon::parse($header['requisition_date'])),
                'created_by' => auth()->id(),
            ]);
            $requisition->fill($header)->save();
            $requisition->lines()->delete();

            $total = '0';
            foreach ($lines as $i => $line) {
                $variant = ItemVariant::query()->with('item')->findOrFail($line['item_variant_id']);
                $factor = $this->units->factor((int) $line['unit_id'], $variant->item->stock_unit_id, $variant->item_id)
                    ?? throw new DocumentException("No conversion from the chosen unit to {$variant->item->code}'s stock unit.");
                $rate = isset($line['estimated_rate']) && $line['estimated_rate'] !== '' ? (string) $line['estimated_rate'] : null;
                if ($rate !== null) {
                    $total = Decimal::add($total, Decimal::mul($line['quantity'], $rate));
                }
                $requisition->lines()->create([
                    'item_variant_id' => $variant->id, 'description' => ($line['description'] ?? '') ?: null, 'quantity' => $line['quantity'],
                    'unit_id' => $line['unit_id'], 'unit_factor' => (string) $factor->toScale(6, RoundingMode::HalfUp), 'estimated_rate' => $rate,
                    'required_date' => ($line['required_date'] ?? null) ?: null, 'preferred_vendor_id' => ($line['preferred_vendor_id'] ?? null) ?: null,
                    'sort_order' => $i,
                ]);
            }
            $requisition->forceFill(['estimated_total' => $total])->save();

            return $requisition;
        }, retry: $requisition === null);
    }

    /** An approver turns the draft down; the reason is logged and shown. */
    public function reject(PurchaseRequisition $requisition, string $reason): void
    {
        $this->requireReason($reason);
        DB::transaction(function () use ($requisition, $reason) {
            $locked = PurchaseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            if (! $locked->isDraft()) {
                throw new DocumentException("{$locked->number} is not waiting for approval.");
            }
            SeparationOfDuties::assertNotCreator($locked->created_by, $locked->number);
            $locked->forceFill(['status' => PurchaseRequisition::REJECTED, 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            app(ApprovalLimits::class)->void($locked, 'Rejected: '.$reason);
            activity('documents')->performedOn($locked)->event('rejected')->withProperties(['reason' => $reason])->log('Rejected');
        });
        $requisition->refresh();
    }

    /** The rest of an approved requisition is no longer needed. */
    public function close(PurchaseRequisition $requisition, string $reason): void
    {
        $this->requireReason($reason);
        DB::transaction(function () use ($requisition, $reason) {
            $locked = PurchaseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            if (! in_array($locked->status, PurchaseRequisition::ORDERABLE, true)) {
                throw new DocumentException("{$locked->number} has nothing open to close.");
            }
            foreach ($locked->lines()->lockForUpdate()->get() as $line) {
                $line->update(['closed_qty' => Decimal::add($line->closed_qty, $line->remaining(), 4)]);
            }
            $locked->forceFill(['status' => PurchaseRequisition::CLOSED, 'closed_at' => now(), 'close_reason' => $reason])->save();
            activity('documents')->performedOn($locked)->event('closed')->withProperties(['reason' => $reason])->log('Closed');
        });
        $requisition->refresh();
    }

    /**
     * Approved lines still to order.
     *
     * @return Builder<PurchaseRequisitionLine>
     */
    public function openLines(): Builder
    {
        return PurchaseRequisitionLine::query()
            ->whereHas('requisition', fn ($q) => $q->whereIn('status', PurchaseRequisition::ORDERABLE))
            ->whereRaw('quantity > ordered_qty + closed_qty');
    }

    /**
     * Creates draft purchase orders, one per vendor, from requisition lines.
     *
     * @param  list<array{line_id: int, vendor_id: int, quantity: string, rate: string}>  $picks
     * @return Collection<int, PurchaseOrder>
     */
    public function convert(array $picks, string $orderDate): Collection
    {
        if ($picks === []) {
            throw new DocumentException('Choose at least one line to order.');
        }

        return DB::transaction(function () use ($picks, $orderDate) {
            $lines = PurchaseRequisitionLine::query()->with(['requisition', 'variant.item'])->whereIn('id', array_column($picks, 'line_id'))->lockForUpdate()->get()->keyBy('id');
            $byVendor = [];
            foreach ($picks as $pick) {
                $line = $lines->get($pick['line_id']) ?? throw new DocumentException('A requisition line was not found.');
                if (! in_array($line->requisition->status, PurchaseRequisition::ORDERABLE, true)) {
                    throw new DocumentException("{$line->requisition->number} is not approved or open.");
                }
                if (Decimal::compare($pick['quantity'], '0') <= 0 || Decimal::compare($pick['quantity'], $line->remaining()) > 0) {
                    throw new DocumentException("{$line->requisition->number}: order between 0 and ".Decimal::round($line->remaining(), 4)." of {$line->variant->item->code}.");
                }
                if (! Vendor::query()->whereKey($pick['vendor_id'])->where('is_active', true)->exists()) {
                    throw new DocumentException('Choose an active vendor for every line.');
                }
                $byVendor[$pick['vendor_id']][] = ['line' => $line, 'quantity' => $pick['quantity'], 'rate' => $pick['rate']];
            }

            $orders = collect();
            foreach ($byVendor as $vendorId => $rows) {
                $numbers = collect($rows)->map(fn ($r) => $r['line']->requisition->number)->unique()->implode(', ');
                $orders->push(app(PurchaseOrders::class)->saveDraft(null, [
                    'vendor_id' => $vendorId, 'order_date' => $orderDate, 'expected_date' => null, 'payment_terms' => Vendor::query()->whereKey($vendorId)->value('payment_terms'),
                    'notes' => __('From requisition :numbers', ['numbers' => $numbers]),
                ], array_map(fn ($r) => [
                    'item_variant_id' => $r['line']->item_variant_id, 'stage_id' => null, 'description' => $r['line']->description,
                    'quantity' => $r['quantity'], 'unit_id' => $r['line']->unit_id, 'rate' => $r['rate'],
                    'expected_date' => ($r['line']->required_date ?? $r['line']->requisition->required_date)?->format('Y-m-d'),
                    'requisition_line_id' => $r['line']->id,
                ], $rows)));
            }

            return $orders;
        });
    }

    /**
     * Recomputes ordered quantities from linked purchase order lines (cancelled
     * orders and quantities closed short do not count) and the status.
     *
     * @param  iterable<int|null>  $lineIds
     */
    public function refreshLines(iterable $lineIds): void
    {
        $ids = collect($lineIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        $requisitionIds = PurchaseRequisitionLine::query()->whereIn('id', $ids)->distinct()->pluck('purchase_requisition_id');
        foreach (PurchaseRequisition::query()->whereIn('id', $requisitionIds)->get() as $requisition) {
            $this->refresh($requisition);
        }
    }

    public function refresh(PurchaseRequisition $requisition): void
    {
        DB::transaction(function () use ($requisition) {
            $locked = PurchaseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            $anyOrdered = false;
            $allDone = true;
            foreach ($locked->lines()->get() as $line) {
                $stock = PurchaseOrderLine::query()->where('requisition_line_id', $line->id)
                    ->whereHas('order', fn ($q) => $q->where('status', '!=', DocumentStatus::CANCELLED))->get()
                    ->reduce(fn (string $sum, PurchaseOrderLine $l) => Decimal::add($sum, Decimal::mul(Decimal::sub($l->quantity, $l->closed_short_qty, 4), $l->unit_factor, 6), 6), '0');
                $ordered = Decimal::div($stock, $line->unit_factor, 4);
                if (Decimal::compare($ordered, $line->ordered_qty) !== 0) {
                    $line->update(['ordered_qty' => $ordered]);
                }
                $anyOrdered = $anyOrdered || Decimal::compare($ordered, '0') > 0;
                $allDone = $allDone && Decimal::isZero($line->fresh()?->remaining() ?? '0');
            }
            if (in_array($locked->status, [DocumentStatus::APPROVED, PurchaseRequisition::PARTLY_ORDERED, PurchaseRequisition::ORDERED], true)) {
                $status = $allDone && $anyOrdered ? PurchaseRequisition::ORDERED : ($anyOrdered ? PurchaseRequisition::PARTLY_ORDERED : DocumentStatus::APPROVED);
                if ($status !== $locked->status) {
                    $locked->forceFill(['status' => $status])->save();
                }
            }
        });
        $requisition->refresh();
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required.');
        }
        if (mb_strlen($reason) > 500) {
            throw new DocumentException('Keep the reason to 500 characters or fewer.');
        }
    }
}
