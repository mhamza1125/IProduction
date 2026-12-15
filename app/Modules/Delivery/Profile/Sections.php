<?php

namespace App\Modules\Delivery\Profile;

use App\Modules\Delivery\Models\CreditNote;
use App\Modules\Delivery\Models\Delivery;
use App\Modules\Delivery\Models\DeliveryReturn;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\People\Models\Customer;
use App\Support\Format;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Deliveries, invoices, credit notes and returns on customer profiles. */
final class Sections
{
    public static function register(): void
    {
        ProfileSections::register(new ProfileSection('delivery.deliveries', 'Deliveries', [Customer::class], 'deliveries.view',
            fn (Model $c) => Delivery::query()->where('customer_id', $c->getKey()), 'delivery_date',
            fn (Model $d) => ProfileRows::document($d, null, null, $d->getAttribute('shipment_method') ? (string) $d->getAttribute('shipment_method') : null), order: 20));
        ProfileSections::register(new ProfileSection('delivery.invoices', 'Invoices', [Customer::class], 'invoices.view',
            fn (Model $c) => Invoice::query()->where('customer_id', $c->getKey()), 'invoice_date',
            fn (Model $i) => ProfileRows::document($i, 'total', 'currency_code', $i->getAttribute('due_date') ? __('Due :date', ['date' => Format::date($i->getAttribute('due_date'))]) : null),
            'total', 'currency_code', null, ['cancelled', 'draft'], 21));
        ProfileSections::register(new ProfileSection('delivery.credit_notes', 'Credit notes', [Customer::class], 'credit_notes.view',
            fn (Model $c) => CreditNote::query()->where('customer_id', $c->getKey()), 'credit_date',
            fn (Model $n) => ProfileRows::document($n, 'total', 'currency_code'), 'total', 'currency_code', null, ['cancelled', 'draft'], 22));
        ProfileSections::register(new ProfileSection('delivery.returns', 'Delivery returns', [Customer::class], 'delivery_returns.view',
            fn (Model $c) => DeliveryReturn::query()->where('customer_id', $c->getKey()), 'return_date',
            fn (Model $r) => ProfileRows::document($r, null, null, __(':qty pieces', ['qty' => Format::qty((string) $r->getAttribute('quantity'))])), order: 23));
    }
}
