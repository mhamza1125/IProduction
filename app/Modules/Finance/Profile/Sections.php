<?php

namespace App\Modules\Finance\Profile;

use App\Modules\Finance\Models\Cheque;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Support\Format;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Money records on profiles: receipts, payments, expenses and cheques. */
final class Sections
{
    public static function register(): void
    {
        $everyone = [Customer::class, Vendor::class, Employee::class, Contractor::class];
        ProfileSections::register(new ProfileSection('finance.receipts', 'Receipts', [Customer::class], 'receipts.view',
            fn (Model $c) => Receipt::query()->where('customer_id', $c->getKey()), 'receipt_date',
            fn (Model $r) => ProfileRows::document($r, 'amount', 'currency_code', $r->getAttribute('reference') ? (string) $r->getAttribute('reference') : null),
            'amount', 'currency_code', null, ['cancelled', 'draft', 'reversed'], 25));
        // Payments to anyone: the payee is a customer (refund), vendor, employee or contractor. Pay to employees needs salary access.
        ProfileSections::register(new ProfileSection('finance.payments', 'Payments', $everyone, 'payments.view',
            fn (Model $p) => Payment::query()->with('moneyAccount')->where('payee_type', $p->getMorphClass())->where('payee_id', $p->getKey()), 'payment_date',
            fn (Model $p) => ['amount' => Format::money((string) $p->getAttribute('amount'), (string) ($p->getAttribute('moneyAccount')?->getAttribute('currency_code') ?? base_currency()))]
                + ProfileRows::document($p, null, null, trim(($p->getAttribute('cheque_no') ? __('Cheque :no', ['no' => $p->getAttribute('cheque_no')]).' ' : '').(string) $p->getAttribute('reference')) ?: null),
            null, null, null, ['cancelled', 'draft', 'reversed'], 40));
        ProfileSections::register(new ProfileSection('finance.expenses', 'Expenses', [Vendor::class], 'expenses.view',
            fn (Model $v) => Expense::query()->where('vendor_id', $v->getKey()), 'expense_date',
            fn (Model $e) => ProfileRows::document($e, 'amount', null, $e->getAttribute('reference') ? (string) $e->getAttribute('reference') : null),
            'amount', null, null, ['cancelled', 'draft'], 37));
        ProfileSections::register(new ProfileSection('finance.cheques', 'Cheques', $everyone, 'cheques.view',
            fn (Model $p) => Cheque::query()->where('party_type', $p->getMorphClass())->where('party_id', $p->getKey()), 'cheque_date',
            fn (Model $c) => ['title' => (string) $c->getAttribute('cheque_no'), 'detail' => $c->getAttribute('direction') === 'issued' ? __('Issued') : __('Received'),
                'status' => (string) $c->getAttribute('status'), 'amount' => Format::money((string) $c->getAttribute('amount'), (string) $c->getAttribute('currency_code')),
                'url' => route('finance.cheques.index')], order: 41));
    }
}
