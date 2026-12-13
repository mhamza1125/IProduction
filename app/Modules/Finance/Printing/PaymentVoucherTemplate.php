<?php

namespace App\Modules\Finance\Printing;

use App\Modules\Finance\Models\Payment;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Payment voucher for print templates (Y2). */
class PaymentVoucherTemplate extends TemplateType
{
    public function key(): string
    {
        return 'payment';
    }

    public function label(): string
    {
        return 'Payment voucher';
    }

    public function permission(): string
    {
        return 'payments.print';
    }

    public function fields(): array
    {
        return ['date' => 'Date', 'paid_from' => 'Paid from', 'method' => 'Method', 'reference' => 'Reference', 'cheque' => 'Cheque', 'notes' => 'Notes'];
    }

    public function columns(): array
    {
        return ['description' => 'Description', 'amount' => 'Amount'];
    }

    public function defaultSignatures(): array
    {
        return ['Prepared by', 'Approved by', 'Received by'];
    }

    public function data(Model $record): array
    {
        /** @var Payment $p */
        $p = $record->loadMissing(['payee', 'moneyAccount', 'method', 'expenseAccount', 'allocations.allocatable']);
        $currency = $p->moneyAccount->currency_code;
        $lines = [];
        foreach ($p->allocations as $a) {
            $doc = $a->allocatable;
            $lines[] = ['description' => (string) ($doc?->getAttribute('number') ?? __('Allocated')), 'amount' => Format::money($a->amount)];
        }
        if ($lines === []) {
            $lines[] = ['description' => $p->expenseAccount ? $p->expenseAccount->code.' '.$p->expenseAccount->name : (string) __('Payment'), 'amount' => Format::money($p->amount)];
        }

        return [
            'heading' => (string) __('Payment voucher'), 'number' => $p->number, 'party' => [(string) ($p->payee?->getAttribute('name') ?? $p->expenseAccount?->name)],
            'fields' => ['date' => Format::date($p->payment_date), 'paid_from' => $p->moneyAccount->name, 'method' => (string) $p->method?->getAttribute('name'),
                'reference' => (string) $p->reference, 'cheque' => trim($p->cheque_no.' '.($p->cheque_date ? Format::date($p->cheque_date) : '')), 'notes' => (string) $p->notes],
            'lines' => $lines,
            'totals' => array_filter(['Withholding' => (float) $p->withholding_amount ? Format::money($p->withholding_amount, $currency) : null, 'Paid' => Format::money($p->amount, $currency)]),
            'custom' => [],
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Payment voucher'), 'number' => 'PAY-26-0031', 'party' => ['Sialkot Leather Co'],
            'fields' => ['date' => '25-03-2026', 'paid_from' => 'Meezan current', 'method' => 'Cheque', 'reference' => 'PO-26-0012', 'cheque' => '000451 25-03-2026', 'notes' => ''],
            'lines' => [['description' => 'BILL-26-0018', 'amount' => '207,000.00']], 'totals' => ['Paid' => base_currency().' 207,000.00'], 'custom' => []];
    }
}
