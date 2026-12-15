<?php

namespace App\Modules\Purchasing\Profile;

use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\DebitNote;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Format;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Purchasing records on vendor profiles. */
final class Sections
{
    public static function register(): void
    {
        $doc = fn (string $key, string $label, string $class, string $perm, string $date, ?string $amount, int $order, array $exclude = ['cancelled', 'draft']) => ProfileSections::register(new ProfileSection(
            $key, $label, [Vendor::class], $perm, fn (Model $v) => $class::query()->where('vendor_id', $v->getKey()), $date,
            fn (Model $d) => ProfileRows::document($d, $amount), $amount, null, null, $exclude, $order));
        $doc('purchasing.orders', 'Purchase orders', PurchaseOrder::class, 'purchase_orders.view', 'order_date', 'total', 30);
        $doc('purchasing.receipts', 'Goods receipts', GoodsReceipt::class, 'goods_receipts.view', 'receipt_date', null, 31);
        $doc('purchasing.bills', 'Vendor bills', VendorBill::class, 'vendor_bills.view', 'bill_date', 'total', 32);
        $doc('purchasing.returns', 'Purchase returns', PurchaseReturn::class, 'purchase_returns.view', 'return_date', 'total', 33);
        $doc('purchasing.debit_notes', 'Debit notes', DebitNote::class, 'debit_notes.view', 'note_date', 'total', 34);
        $doc('purchasing.landed_costs', 'Landed costs', LandedCost::class, 'landed_costs.view', 'cost_date', 'total', 35);
        ProfileSections::register(new ProfileSection('purchasing.inspections', 'Quality inspections', [Vendor::class], 'quality_inspections.view',
            fn (Model $v) => QualityInspection::query()->with(['variant', 'receipt'])->where('vendor_id', $v->getKey()), 'created_at',
            fn (Model $i) => ['title' => (string) $i->getAttribute('receipt')?->getAttribute('number'), 'detail' => $i->getAttribute('variant')?->getAttribute('sku').' · '.Format::qty((string) $i->getAttribute('quantity'))
                .($i->getAttribute('status') === 'done' ? ' · '.__('rejected :qty', ['qty' => Format::qty((string) $i->getAttribute('rejected_qty'))]) : ''),
                'status' => (string) $i->getAttribute('status'), 'url' => route('purchasing.inspections.show', $i)], order: 36));
    }
}
