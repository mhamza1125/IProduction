<?php

namespace App\Modules\Sales\Profile;

use App\Modules\People\Models\Customer;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Sales records on customer profiles. */
final class Sections
{
    public static function register(): void
    {
        ProfileSections::register(new ProfileSection('sales.quotations', 'Quotations', [Customer::class], 'quotations.view',
            fn (Model $c) => Quotation::query()->where('customer_id', $c->getKey()), 'quote_date',
            fn (Model $q) => ProfileRows::document($q, 'total', 'currency_code'), 'total', 'currency_code', null, ['cancelled', 'expired', 'rejected'], 10));
        ProfileSections::register(new ProfileSection('sales.orders', 'Sales orders', [Customer::class], 'sales_orders.view',
            fn (Model $c) => SalesOrder::query()->where('customer_id', $c->getKey()), 'order_date',
            fn (Model $o) => ProfileRows::document($o, 'total', 'currency_code', $o->getAttribute('customer_po_number') ? __('Customer PO :po', ['po' => $o->getAttribute('customer_po_number')]) : null),
            'total', 'currency_code', null, ['cancelled', 'draft'], 11));
    }
}
