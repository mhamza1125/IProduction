<?php

namespace App\Modules\Reports\Definitions\Sales;

use App\Modules\Reports\Support\Column;
use App\Modules\Reports\Support\Report;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Quotation-to-order conversion (P12) per customer and currency: quotations
 * (latest revision of each number) dated in the period, how many became
 * orders, and the value quoted vs. ordered.
 */
class QuotationConversion extends Report
{
    public function key(): string
    {
        return 'quotation-conversion';
    }

    public function title(): string
    {
        return 'Quotation conversion';
    }

    public function group(): string
    {
        return 'Sales';
    }

    public function description(): string
    {
        return 'Quotations, how many became sales orders, and the value quoted vs. ordered.';
    }

    public function permissions(): array
    {
        return ['quotations.view'];
    }

    public function filters(): array
    {
        return [...$this->dateRange(now()->startOfYear()->toDateString())];
    }

    public function columns(): array
    {
        return [
            new Column('customer', 'Customer'), new Column('quotations', 'Quotations', 'number', total: true), new Column('converted', 'Converted', 'number', total: true),
            new Column('rejected', 'Rejected', 'number', total: true), new Column('expired', 'Expired', 'number', total: true), new Column('rate', 'Conversion %'),
            new Column('quoted', 'Value quoted', 'money', 'currency'), new Column('ordered', 'Value ordered', 'money', 'currency'), new Column('currency', 'Currency'),
        ];
    }

    protected function build(array $filters): iterable
    {
        return $this->quotationRows([$this->from($filters)?->toDateString(), $this->to($filters)?->toDateString()]);
    }

    /**
     * @param  array{0: string|null, 1: string|null}  $range
     * @return list<array<string, mixed>>
     */
    private function quotationRows(array $range): array
    {
        $latest = DB::table('quotations')->select('number', DB::raw('MAX(revision) as revision'))->groupBy('number');
        $quotes = DB::table('quotations as q')->joinSub($latest, 'l', fn ($j) => $j->on('l.number', '=', 'q.number')->on('l.revision', '=', 'q.revision'))
            ->join('customers as c', 'c.id', '=', 'q.customer_id')->whereBetween('q.quote_date', $range)
            ->get(['q.number', 'q.status', 'q.total', 'q.currency_code', 'c.name']);
        $ordered = DB::table('sales_orders as o')->join('quotations as q', 'q.id', '=', 'o.quotation_id')->where('o.status', '!=', 'cancelled')
            ->whereIn('q.number', DB::table('quotations')->whereBetween('quote_date', $range)->select('number'))->groupBy('q.number')->selectRaw('q.number as number, SUM(o.total) as total')->get()->mapWithKeys(fn ($r) => [(string) $r->number => (string) $r->total]);

        $out = [];
        foreach ($quotes as $q) {
            $key = $q->name.'|'.$q->currency_code;
            $out[$key] ??= ['customer' => $q->name, 'quotations' => 0, 'converted' => 0, 'rejected' => 0, 'expired' => 0, 'rate' => '', 'quoted' => '0', 'ordered' => '0', 'currency' => $q->currency_code];
            $out[$key]['quotations']++;
            $out[$key]['quoted'] = Decimal::add($out[$key]['quoted'], (string) $q->total);
            if ($ordered->has($q->number)) {
                $out[$key]['converted']++;
                $out[$key]['ordered'] = Decimal::add($out[$key]['ordered'], (string) $ordered[$q->number]);
            }
            if ($q->status === 'rejected') {
                $out[$key]['rejected']++;
            }
            if ($q->status === 'expired') {
                $out[$key]['expired']++;
            }
        }
        foreach ($out as &$row) {
            $row['rate'] = round($row['converted'] * 100 / max(1, $row['quotations'])).'%';
        }

        return array_values($out);
    }
}
