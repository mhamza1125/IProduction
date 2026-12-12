<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Purchase (input) tax by tax code for a period, from posted vendor bills
 * that use the tax engine; bills with a typed tax amount are one line.
 */
class PurchaseTaxSummary extends Report
{
    public function key(): string
    {
        return 'purchase-tax-summary';
    }

    public function title(): string
    {
        return 'Purchase tax summary';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Input tax on posted vendor bills by tax code, for a period.';
    }

    public function modules(): array
    {
        return ['purchasing'];
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'vendor_bills.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange()];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Tax code'), new Column('name', 'Name'), new Column('rate', 'Rate'), new Column('documents', 'Bills', 'number'),
            new Column('base', 'Taxable value', 'money', total: true), new Column('tax', 'Tax', 'money', total: true),
        ];
    }

    protected function build(array $filters): iterable
    {
        $range = [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()];
        $rows = DB::table('tax_lines as t')->join('vendor_bills as b', 'b.id', '=', 't.taxable_id')->join('tax_codes as c', 'c.id', '=', 't.tax_code_id')
            ->where('t.taxable_type', (new VendorBill)->getMorphClass())
            ->whereNotNull('b.posted_at')->whereNull('b.cancelled_at')->whereBetween('b.bill_date', $range)
            ->groupBy('c.code', 'c.name', 't.rate')->orderBy('c.code')
            ->get(['c.code', 'c.name', 't.rate', DB::raw('COUNT(DISTINCT b.id) as documents'), DB::raw('SUM(t.base) as base'), DB::raw('SUM(t.amount) as tax')])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate' => Decimal::round((string) $r->rate, 2).'%', 'documents' => (int) $r->documents, 'base' => (string) $r->base, 'tax' => (string) $r->tax])
            ->all();

        $typed = DB::table('vendor_bills')->whereNull('tax_group_id')->where('tax_amount', '>', 0)
            ->whereNotNull('posted_at')->whereNull('cancelled_at')->whereBetween('bill_date', $range)
            ->first([DB::raw('COUNT(*) as documents'), DB::raw('SUM(goods_amount) as base'), DB::raw('SUM(tax_amount) as tax')]);
        if ($typed && (int) $typed->documents > 0) {
            $rows[] = ['code' => '—', 'name' => 'Tax typed on the bill (no tax code)', 'rate' => '—', 'documents' => (int) $typed->documents, 'base' => (string) $typed->base, 'tax' => (string) $typed->tax];
        }

        return $rows;
    }
}
