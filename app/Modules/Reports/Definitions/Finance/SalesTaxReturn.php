<?php

namespace App\Modules\Reports\Definitions\Finance;

use App\Modules\Delivery\Models\CreditNoteLine;
use App\Modules\Delivery\Models\InvoiceLine;
use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Sales tax return summary (P7): output and further tax by tax code for a
 * period, from posted invoices less posted credit notes, per currency.
 */
class SalesTaxReturn extends Report
{
    public function key(): string
    {
        return 'sales-tax-return';
    }

    public function title(): string
    {
        return 'Sales tax return summary';
    }

    public function group(): string
    {
        return 'Finance';
    }

    public function description(): string
    {
        return 'Output and further tax by tax code: invoices less credit notes, for a period.';
    }

    public function modules(): array
    {
        return ['sales'];
    }

    public function permissions(): array
    {
        return ['ledgers.view', 'invoices.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange()];
    }

    public function columns(): array
    {
        return [
            new Column('code', 'Tax code'), new Column('name', 'Name'), new Column('rate', 'Rate'), new Column('documents', 'Documents', 'number'),
            new Column('base', 'Taxable value', 'money', 'currency', total: true), new Column('tax', 'Tax', 'money', 'currency', total: true), new Column('currency', 'Currency'),
        ];
    }

    protected function build(array $filters): iterable
    {
        $range = [$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()];
        $sources = [
            [(new InvoiceLine)->getMorphClass(), 'invoice_lines', 'invoices', 'invoice_id', 'invoice_date', '1'],
            [(new CreditNoteLine)->getMorphClass(), 'credit_note_lines', 'credit_notes', 'credit_note_id', 'credit_date', '-1'],
        ];
        $rows = [];
        foreach ($sources as [$morph, $lines, $docs, $fk, $dateCol, $sign]) {
            $q = DB::table('tax_lines as t')->join("{$lines} as l", 'l.id', '=', 't.taxable_id')->join("{$docs} as d", 'd.id', '=', "l.{$fk}")
                ->join('tax_codes as c', 'c.id', '=', 't.tax_code_id')
                ->where('t.taxable_type', $morph)->whereIn('c.type', ['output', 'extra'])
                ->whereNotNull('d.posted_at')->whereNull('d.cancelled_at')->whereBetween("d.{$dateCol}", $range)
                ->groupBy('c.id', 'c.code', 'c.name', 't.rate', 'd.currency_code')
                ->get(['c.code', 'c.name', 't.rate', 'd.currency_code', DB::raw('COUNT(DISTINCT d.id) as documents'), DB::raw('SUM(t.base) as base'), DB::raw('SUM(t.amount) as tax')]);
            foreach ($q as $r) {
                $key = $r->code.'|'.$r->rate.'|'.$r->currency_code;
                $rows[$key] ??= ['code' => $r->code, 'name' => $r->name, 'rate' => Decimal::round((string) $r->rate, 2).'%', 'documents' => 0, 'base' => '0', 'tax' => '0', 'currency' => $r->currency_code];
                $rows[$key]['documents'] += (int) $r->documents;
                $rows[$key]['base'] = Decimal::add($rows[$key]['base'], Decimal::mul((string) $r->base, $sign));
                $rows[$key]['tax'] = Decimal::add($rows[$key]['tax'], Decimal::mul((string) $r->tax, $sign));
            }
        }
        ksort($rows);

        return array_values($rows);
    }
}
