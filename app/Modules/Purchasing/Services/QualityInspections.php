<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Catalog\Models\Item;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockStatus;
use App\Modules\Inventory\Services\StockBucket;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Inventory\Services\StockSource;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Quality inspection on receipt (X5).
 *
 * Items marked "inspection required" (or in a category marked so) are
 * received as Under inspection stock (status quarantine, which cannot be
 * issued or reserved), at the inspection location when one is set. Recording
 * the inspection moves the accepted quantity to Available at the receipt's
 * location and the rejected quantity to Rejected; the rejected part can go
 * straight onto a draft purchase return, whose posting is the debit to the
 * vendor (Dr Accounts Payable, Cr Inventory).
 */
class QualityInspections
{
    /** @var array<string, Closure(QualityInspection): void> run in the same transaction after an inspection is recorded */
    private static array $after = [];

    /** @param  Closure(QualityInspection): void  $hook */
    public static function afterInspection(string $key, Closure $hook): void
    {
        self::$after[$key] = $hook;
    }

    public function __construct(
        private readonly Settings $settings,
        private readonly StockLedger $stock,
    ) {}

    public function required(Item $item): bool
    {
        if ($item->inspection_required !== null) {
            return (bool) $item->inspection_required;
        }

        return $item->category_id !== null && in_array($item->category_id, $this->categories(), true);
    }

    /** @return list<int> item categories whose items need inspection */
    public function categories(): array
    {
        return array_values(array_map('intval', (array) $this->settings->get('purchasing.inspection_categories', [])));
    }

    public function location(): ?int
    {
        $id = $this->settings->get('purchasing.inspection_location_id');

        return $id ? (Location::query()->whereKey((int) $id)->where('is_active', true)->value('id')) : null;
    }

    /**
     * @param  list<int>  $categories
     */
    public function configure(array $categories, ?int $locationId): void
    {
        $valid = Lookup::query()->where('type', 'item_category')->whereIn('id', $categories)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($locationId !== null && ! Location::query()->whereKey($locationId)->where('is_active', true)->exists()) {
            throw new DocumentException('Choose an active location.');
        }
        $this->settings->setMany(['purchasing.inspection_categories' => array_values($valid), 'purchasing.inspection_location_id' => $locationId]);
    }

    /**
     * Called while a goods receipt posts: the status and location the accepted
     * stock goes to, and the inspection to record afterwards.
     *
     * @return array{status: string, location_id: int}
     */
    public function receivingBucket(GoodsReceiptLine $line, Item $item): array
    {
        if (! $this->required($item)) {
            return ['status' => StockStatus::AVAILABLE, 'location_id' => $line->location_id];
        }

        return ['status' => StockStatus::QUARANTINE, 'location_id' => $this->location() ?? $line->location_id];
    }

    /** Opens the pending inspection for a posted receipt line whose stock went to quarantine. */
    public function open(GoodsReceipt $receipt, GoodsReceiptLine $line, int $locationId, string $stockQty): QualityInspection
    {
        return QualityInspection::query()->create([
            'goods_receipt_line_id' => $line->id, 'goods_receipt_id' => $receipt->id, 'vendor_id' => $receipt->vendor_id,
            'item_variant_id' => $line->item_variant_id, 'lot_id' => $line->lot_id, 'location_id' => $locationId,
            'target_location_id' => $line->location_id, 'stage_id' => $line->stage_id, 'quantity' => $stockQty,
            'status' => QualityInspection::PENDING,
        ]);
    }

    /**
     * Records the result. $data: inspected_on, sample_size, accepted_qty, rejected_qty, rejection_reasons (lookup ids), remarks, return (bool).
     *
     * @param  array<string, mixed>  $data
     */
    public function record(QualityInspection $inspection, array $data): QualityInspection
    {
        DB::transaction(function () use ($inspection, $data) {
            $locked = QualityInspection::query()->lockForUpdate()->findOrFail($inspection->id);
            if ($locked->status !== QualityInspection::PENDING) {
                throw new DocumentException(__('This inspection is already recorded.'));
            }
            $accepted = Decimal::round((string) $data['accepted_qty'], 4);
            $rejected = Decimal::round((string) $data['rejected_qty'], 4);
            if (Decimal::isNegative($accepted) || Decimal::isNegative($rejected) || Decimal::compare(Decimal::add($accepted, $rejected, 4), $locked->quantity) !== 0) {
                throw new DocumentException(__('Accepted + rejected must equal the :qty received.', ['qty' => Decimal::round($locked->quantity, 4)]));
            }
            $sample = isset($data['sample_size']) && $data['sample_size'] !== '' ? Decimal::round((string) $data['sample_size'], 4) : null;
            if ($sample !== null && (Decimal::compare($sample, '0') <= 0 || Decimal::compare($sample, $locked->quantity) > 0)) {
                throw new DocumentException(__('The sample cannot be more than the quantity received.'));
            }
            $reasons = array_values(array_unique(array_map('intval', (array) ($data['rejection_reasons'] ?? []))));
            if (Decimal::compare($rejected, '0') > 0 && $reasons === []) {
                throw new DocumentException(__('Give the reason for the rejection.'));
            }
            if ($reasons !== [] && Lookup::query()->where('type', 'rejection_reason')->whereIn('id', $reasons)->count() !== count($reasons)) {
                throw new DocumentException(__('Choose reasons from the list.'));
            }

            $date = Carbon::parse((string) $data['inspected_on']);
            $source = new StockSource($locked, $date, $locked->id);
            $from = new StockBucket($locked->item_variant_id, $locked->stage_id, StockStatus::QUARANTINE, $locked->location_id, $locked->lot_id);
            if (Decimal::compare($accepted, '0') > 0) {
                $this->stock->transfer($from, new StockBucket($locked->item_variant_id, $locked->stage_id, StockStatus::AVAILABLE, $locked->target_location_id, $locked->lot_id), $accepted, $source);
            }
            if (Decimal::compare($rejected, '0') > 0) {
                $this->stock->transfer($from, new StockBucket($locked->item_variant_id, $locked->stage_id, StockStatus::REJECTED, $locked->location_id, $locked->lot_id), $rejected, $source);
            }

            $locked->fill([
                'status' => QualityInspection::DONE, 'inspector_id' => auth()->id(), 'inspected_on' => $date->format('Y-m-d'), 'sample_size' => $sample,
                'accepted_qty' => $accepted, 'rejected_qty' => $rejected, 'rejection_reasons' => $reasons ?: null,
                'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
            ])->save();

            if (! empty($data['return']) && Decimal::compare($rejected, '0') > 0) {
                $locked->forceFill(['purchase_return_id' => $this->draftReturn($locked, $date)->id])->save();
            }
            foreach (self::$after as $hook) {
                $hook($locked);
            }
        });

        return $inspection->refresh();
    }

    /** A draft purchase return for the rejected quantity; posting it debits the vendor. */
    private function draftReturn(QualityInspection $inspection, Carbon $date): PurchaseReturn
    {
        $cost = (string) ($inspection->lot->unit_cost ?? '0');
        $reasons = Lookup::query()->whereIn('id', $inspection->rejection_reasons ?? [])->pluck('name')->implode(', ');
        $return = PurchaseReturn::query()->create([
            'number' => app(DocumentNumber::class)->next('purchase_return', $date), 'vendor_id' => $inspection->vendor_id,
            'goods_receipt_id' => $inspection->goods_receipt_id, 'return_date' => $date->format('Y-m-d'),
            'reason' => mb_substr(__('Failed inspection: :reasons', ['reasons' => $reasons]), 0, 500), 'replacement_required' => false,
            'total' => Decimal::mul($inspection->rejected_qty, $cost), 'created_by' => auth()->id(),
        ]);
        $return->lines()->create([
            'goods_receipt_line_id' => $inspection->goods_receipt_line_id, 'item_variant_id' => $inspection->item_variant_id, 'lot_id' => $inspection->lot_id,
            'status' => StockStatus::REJECTED, 'location_id' => $inspection->location_id, 'quantity' => $inspection->rejected_qty,
            'rate' => $cost, 'amount' => Decimal::mul($inspection->rejected_qty, $cost),
        ]);

        return $return;
    }
}
