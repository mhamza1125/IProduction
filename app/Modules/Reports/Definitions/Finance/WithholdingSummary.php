<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Finance\Models\Payment;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Filter;
use App\Modules\Reports\Support\Report;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Withholding tax per party and period (P7): tax we withheld from vendors and
 * contractors on posted payments, and tax customers withheld from us on posted
 * receipts. The basis for withholding certificates and statements.
 */
class WithholdingSummary extends Report
{
    public function key(): string
    {
        return 'withholding-summary';
    }

    public function title(): string
    {
        return 'Withholding tax by party';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Tax withheld from vendors and contractors, and by customers, per party and tax code.';
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'payments.view', 'receipts.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange(), new Filter('side', 'Side', options: ['withheld' => 'We withheld (payments)', 'suffered' => 'Withheld from us (receipts)'])];
    }

    public function columns(): array
    {
        return [
            new Column('side', 'Side'), new Column('party', 'Party'), new Column('code', 'Tax code'), new Column('rate', 'Rate'), new Column('documents', 'Documents', 'number'),
            new Column('base', 'Amount paid / cleared', 'money', 'currency', total: true), new Column('tax', 'Withheld', 'money', 'currency', total: true), new Column('currency', 'Currency'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $range = [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()];
        $rows = [];
        if (($filters['side'] ?? '') !== 'suffered') {
            $payments = DB::table('tax_lines as t')->join('payments as p', 'p.id', '=', 't.taxable_id')->join('tax_codes as c', 'c.id', '=', 't.tax_code_id')
                ->where('t.taxable_type', (new Payment)->getMorphClass())->whereNotNull('p.posted_at')->whereNull('p.cancelled_at')->whereBetween('p.payment_date', $range)
                ->groupBy('p.payee_type', 'p.payee_id', 'c.code', 't.rate')
                ->get(['p.payee_type', 'p.payee_id', 'c.code', 't.rate', DB::raw('COUNT(DISTINCT p.id) as documents'), DB::raw('SUM(t.base) as base'), DB::raw('SUM(t.amount) as tax')]);
            foreach ($payments as $r) {
                $class = Relation::getMorphedModel((string) $r->payee_type) ?? (string) $r->payee_type;
                $party = class_exists($class) ? $class::query()->find($r->payee_id) : null;
                $rows[] = ['side' => 'We withheld', 'party' => $party?->getAttribute('name') ?? '—', 'code' => $r->code, 'rate' => rtrim(rtrim((string) $r->rate, '0'), '.').'%',
                    'documents' => (int) $r->documents, 'base' => (string) $r->base, 'tax' => (string) $r->tax, 'currency' => base_currency()];
            }
        }
        if (($filters['side'] ?? '') !== 'withheld') {
            $receipts = DB::table('receipt_deductions as d')->join('receipts as r', 'r.id', '=', 'd.receipt_id')->join('tax_codes as c', 'c.id', '=', 'd.tax_code_id')
                ->join('customers as cu', 'cu.id', '=', 'r.customer_id')
                ->whereNotNull('r.posted_at')->whereNull('r.cancelled_at')->whereBetween('r.receipt_date', $range)
                ->groupBy('cu.name', 'c.code', 'c.rate', 'r.currency_code')
                ->get(['cu.name', 'c.code', 'c.rate', 'r.currency_code', DB::raw('COUNT(DISTINCT r.id) as documents'), DB::raw('SUM(r.amount) as base'), DB::raw('SUM(d.amount) as tax')]);
            foreach ($receipts as $r) {
                $rows[] = ['side' => 'Withheld from us', 'party' => $r->name, 'code' => $r->code, 'rate' => rtrim(rtrim((string) $r->rate, '0'), '.').'%',
                    'documents' => (int) $r->documents, 'base' => (string) $r->base, 'tax' => (string) $r->tax, 'currency' => $r->currency_code];
            }
        }

        return $rows;
    }
}
