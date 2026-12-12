<?php

namespace Database\Seeders;

use App\Modules\Delivery\Models\Invoice;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Large-factory volume for performance work (P19), on top of the demo company:
 * five years of items, customers, sales orders, posted invoices with their
 * journals, stock movements and payroll. Rows are bulk-inserted (consistent:
 * journals balance, stock movements stay within their lots) so millions of
 * rows load in minutes; stock balances are rebuilt from the movements after.
 *
 * Only for a disposable *_perf database: run it with `php artisan perf:seed`.
 * At scale 1: 20,000 variants, 2,000 customers, 50,000 sales orders,
 * 500,000 stock movements, 200,000 journal lines, 300 employees with payroll.
 */
class VolumeSeeder extends Seeder
{
    public float $scale = 1.0;

    private const CHUNK = 2000;

    private string $now;

    public function run(): void
    {
        $this->now = now()->toDateTimeString();
        mt_srand(20261212);
        DB::connection()->disableQueryLog();

        $variants = $this->items((int) round(4000 * $this->scale), 5);
        $customers = $this->customers((int) round(2000 * $this->scale));
        $this->salesAndInvoices((int) round(50000 * $this->scale), $variants, $customers);
        $this->stock($variants, (int) round(500000 * $this->scale));
        $this->payroll((int) round(300 * $this->scale), 60);
    }

    private function log(string $message): void
    {
        $this->command?->info('  '.$message);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insert(string $table, array &$rows, bool $force = false): void
    {
        if ($rows !== [] && ($force || count($rows) >= self::CHUNK)) {
            DB::table($table)->insert($rows);
            $rows = [];
        }
    }

    private function date(int $daysAgoMax = 1825, int $daysAgoMin = 0): string
    {
        return now()->subDays(mt_rand($daysAgoMin, $daysAgoMax))->toDateString();
    }

    /** @return list<int> variant ids */
    private function items(int $items, int $perItem): array
    {
        $unit = (int) (DB::table('units')->where('symbol', 'pcs')->value('id') ?? DB::table('units')->value('id'));
        $category = DB::table('lookups')->where('type', 'item_category')->value('id');
        $start = (int) DB::table('items')->max('id');
        $rows = [];
        for ($i = 1; $i <= $items; $i++) {
            $rows[] = ['code' => sprintf('PV-%05d', $i), 'name' => 'Volume item '.$i, 'type' => ['raw_material', 'finished_good', 'semi_finished'][$i % 3],
                'category_id' => $category, 'stock_unit_id' => $unit, 'default_selling_price' => mt_rand(100, 9000).'.00', 'default_purchase_cost' => mt_rand(50, 5000).'.0000',
                'can_buy' => true, 'can_make' => $i % 3 !== 0, 'can_sell' => true, 'track_by_lot' => true, 'is_active' => true, 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('items', $rows);
        }
        $this->insert('items', $rows, true);

        $itemIds = DB::table('items')->where('id', '>', $start)->orderBy('id')->pluck('id')->all();
        $vStart = (int) DB::table('item_variants')->max('id');
        $rows = [];
        foreach ($itemIds as $n => $itemId) {
            for ($v = 1; $v <= $perItem; $v++) {
                $rows[] = ['item_id' => $itemId, 'sku' => sprintf('PV-%05d-%d', $n + 1, $v), 'combination_key' => 'size:'.$v, 'label' => 'Size '.$v,
                    'is_active' => true, 'created_at' => $this->now, 'updated_at' => $this->now];
                $this->insert('item_variants', $rows);
            }
        }
        $this->insert('item_variants', $rows, true);
        $ids = DB::table('item_variants')->where('id', '>', $vStart)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->log(count($itemIds).' items, '.count($ids).' variants');

        return $ids;
    }

    /** @return list<int> customer ids */
    private function customers(int $count): array
    {
        $partyStart = (int) DB::table('parties')->max('id');
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = ['name' => 'Volume customer '.$i, 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('parties', $rows);
        }
        $this->insert('parties', $rows, true);
        $parties = DB::table('parties')->where('id', '>', $partyStart)->orderBy('id')->pluck('id')->all();

        $start = (int) DB::table('customers')->max('id');
        $currency = base_currency();
        $rows = [];
        foreach ($parties as $n => $party) {
            $rows[] = ['party_id' => $party, 'code' => sprintf('PC-%05d', $n + 1), 'name' => 'Volume customer '.($n + 1), 'currency_code' => $currency,
                'email' => 'customer'.($n + 1).'@example.test', 'is_active' => true, 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('customers', $rows);
        }
        $this->insert('customers', $rows, true);
        $ids = DB::table('customers')->where('id', '>', $start)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->log(count($ids).' customers');

        return $ids;
    }

    /**
     * Sales orders (two lines each) and, for each, a posted invoice with its
     * balanced journal (Dr receivable tagged to the customer / Cr sales).
     *
     * @param  list<int>  $variants
     * @param  list<int>  $customers
     */
    private function salesAndInvoices(int $orders, array $variants, array $customers): void
    {
        $unit = (int) (DB::table('units')->where('symbol', 'pcs')->value('id') ?? DB::table('units')->value('id'));
        $ar = (int) DB::table('gl_accounts')->where('system_key', 'accounts_receivable')->value('id');
        $sales = (int) DB::table('gl_accounts')->where('system_key', 'sales')->value('id');
        $cashBook = DB::table('money_accounts')->orderBy('id')->first(['id', 'gl_account_id']);
        $base = base_currency();
        $receiptMorph = (new Receipt)->getMorphClass();
        $receiptId = (int) (DB::table('receipts')->value('id') ?? 1);
        $user = DB::table('users')->value('id');
        $customerMorph = (new Customer)->getMorphClass();
        $invoiceMorph = (new Invoice)->getMorphClass();
        $soStart = (int) DB::table('sales_orders')->max('id');
        $invStart = (int) DB::table('invoices')->max('id');
        $jStart = (int) DB::table('journals')->max('id');

        $so = $lines = $inv = $journals = $jl = $alloc = [];
        for ($i = 1; $i <= $orders; $i++) {
            $date = $this->date();
            $customer = $customers[array_rand($customers)];
            $qty1 = mt_rand(10, 500);
            $qty2 = mt_rand(10, 500);
            $p1 = mt_rand(100, 5000);
            $p2 = mt_rand(100, 5000);
            $total = $qty1 * $p1 + $qty2 * $p2;
            $status = $i % 10 === 0 ? 'approved' : 'closed';
            $so[] = ['number' => sprintf('SO-V-%06d', $i), 'status' => $status, 'created_by' => $user, 'approved_by' => $user, 'approved_at' => $date,
                'customer_id' => $customer, 'order_date' => $date, 'due_date' => $date, 'currency_code' => $base, 'total' => $total.'.00', 'created_at' => $date, 'updated_at' => $date];
            foreach ([[$qty1, $p1], [$qty2, $p2]] as $k => [$q, $p]) {
                $delivered = $status === 'closed' ? $q : 0;
                $lines[] = ['sales_order_id' => $soStart + $i, 'item_variant_id' => $variants[array_rand($variants)], 'quantity' => $q.'.0000', 'unit_id' => $unit,
                    'unit_price' => $p.'.0000', 'line_total' => ($q * $p).'.00', 'delivered_qty' => $delivered, 'invoiced_qty' => $delivered, 'sort_order' => $k,
                    'created_at' => $date, 'updated_at' => $date];
            }
            $inv[] = ['number' => sprintf('INV-V-%06d', $i), 'status' => 'posted', 'created_by' => $user, 'approved_by' => $user, 'approved_at' => $date,
                'posted_by' => $user, 'posted_at' => $date, 'customer_id' => $customer, 'currency_code' => $base, 'invoice_date' => $date, 'due_date' => now()->parse($date)->addDays(30)->toDateString(),
                'subtotal' => $total.'.00', 'tax_total' => '0.00', 'total' => $total.'.00', 'created_at' => $date, 'updated_at' => $date];
            $journals[] = ['number' => sprintf('JV-V-%06d', $i), 'journal_date' => $date, 'currency_code' => $base, 'description' => 'Invoice INV-V-'.sprintf('%06d', $i),
                'source_type' => $invoiceMorph, 'source_id' => $invStart + $i, 'created_by' => $user, 'created_at' => $date];
            $amount = $total.'.00';
            $jl[] = ['journal_id' => sprintf('JV-V-%06d', $i), 'line_date' => $date, 'gl_account_id' => $ar, 'currency_code' => $base, 'debit' => $amount, 'credit' => '0.00',
                'base_debit' => $amount, 'base_credit' => '0.00', 'ledgerable_type' => $customerMorph, 'ledgerable_id' => $customer, 'money_account_id' => null, 'created_at' => $date];
            $jl[] = ['journal_id' => sprintf('JV-V-%06d', $i), 'line_date' => $date, 'gl_account_id' => $sales, 'currency_code' => $base, 'debit' => '0.00', 'credit' => $amount,
                'base_debit' => '0.00', 'base_credit' => $amount, 'ledgerable_type' => null, 'ledgerable_id' => null, 'money_account_id' => null, 'created_at' => $date];
            // The customer pays a month later: Dr Cash Book / Cr receivable, allocated to the invoice
            // (journal ids interleave: invoice, receipt). The last month's invoices are still open.
            $paidOn = now()->parse($date)->addDays(30);
            if ($paidOn->isFuture()) {
                if (count($so) >= self::CHUNK / 2) {
                    $this->flushSales($so, $lines, $inv, $journals, $jl, $alloc);
                }

                continue;
            }
            $paid = $paidOn->toDateString();
            $alloc[] = ['invoice_id' => $invStart + $i, 'source_type' => $receiptMorph, 'source_id' => $receiptId, 'allocation_date' => $paid, 'amount' => $amount,
                'created_by' => $user, 'created_at' => $paid, 'updated_at' => $paid];
            $journals[] = ['number' => sprintf('RV-V-%06d', $i), 'journal_date' => $paid, 'currency_code' => $base, 'description' => 'Receipt for INV-V-'.sprintf('%06d', $i),
                'source_type' => null, 'source_id' => null, 'created_by' => $user, 'created_at' => $paid];
            $jl[] = ['journal_id' => sprintf('RV-V-%06d', $i), 'line_date' => $paid, 'gl_account_id' => (int) $cashBook->gl_account_id, 'currency_code' => $base, 'debit' => $amount, 'credit' => '0.00',
                'base_debit' => $amount, 'base_credit' => '0.00', 'ledgerable_type' => null, 'ledgerable_id' => null, 'money_account_id' => (int) $cashBook->id, 'created_at' => $paid];
            $jl[] = ['journal_id' => sprintf('RV-V-%06d', $i), 'line_date' => $paid, 'gl_account_id' => $ar, 'currency_code' => $base, 'debit' => '0.00', 'credit' => $amount,
                'base_debit' => '0.00', 'base_credit' => $amount, 'ledgerable_type' => $customerMorph, 'ledgerable_id' => $customer, 'money_account_id' => null, 'created_at' => $paid];

            // Four journal lines per order: keep each insert under MySQL's 65,535 placeholders.
            if (count($so) >= self::CHUNK / 2) {
                $this->flushSales($so, $lines, $inv, $journals, $jl, $alloc);
            }
        }
        $this->flushSales($so, $lines, $inv, $journals, $jl, $alloc);

        // The ids above assume consecutive auto-increments: prove every journal balances and has lines.
        $unbalanced = DB::query()->fromSub(DB::table('journals')->where('journals.id', '>', $jStart)
            ->leftJoin('journal_lines', 'journal_lines.journal_id', '=', 'journals.id')
            ->groupBy('journals.id')->havingRaw('coalesce(sum(journal_lines.debit), 0) <> coalesce(sum(journal_lines.credit), 0) or count(journal_lines.id) = 0')
            ->select('journals.id'), 'unbalanced')->count();
        if ($unbalanced > 0 || DB::table('sales_order_lines')->whereNotIn('sales_order_id', DB::table('sales_orders')->select('id'))->exists()) {
            throw new \RuntimeException("Volume data is inconsistent ({$unbalanced} unbalanced journals): auto-increment ids were not consecutive.");
        }
        $this->log($orders.' sales orders, '.($orders * 2).' order lines, '.$orders.' posted invoices, '.DB::table('journals')->where('id', '>', $jStart)->count()
            .' journals with '.DB::table('journal_lines')->whereIn('journal_id', DB::table('journals')->where('id', '>', $jStart)->select('id'))->count().' lines');
    }

    /**
     * @param  list<array<string, mixed>>  $so
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $inv
     * @param  list<array<string, mixed>>  $journals
     * @param  list<array<string, mixed>>  $jl
     * @param  list<array<string, mixed>>  $alloc
     */
    private function flushSales(array &$so, array &$lines, array &$inv, array &$journals, array &$jl, array &$alloc): void
    {
        // Parents first so the order and invoice ids computed above line up with the auto-increment;
        // journal lines carry their journal's number until the journals exist.
        $this->insert('sales_orders', $so, true);
        $this->insert('sales_order_lines', $lines, true);
        $this->insert('invoices', $inv, true);
        $numbers = array_column($journals, 'number');
        $this->insert('journals', $journals, true);
        $ids = DB::table('journals')->whereIn('number', $numbers)->pluck('id', 'number');
        foreach ($jl as &$line) {
            $line['journal_id'] = $ids[$line['journal_id']];
        }
        unset($line);
        $this->insert('journal_lines', $jl, true);
        $this->insert('invoice_allocations', $alloc, true);
    }

    /**
     * One purchase lot per variant, then receipts and issues within each lot
     * (never more out than in), across five years.
     *
     * @param  list<int>  $variants
     */
    private function stock(array $variants, int $movements): void
    {
        $location = (int) DB::table('locations')->orderBy('id')->value('id');
        // Movements point at one real adjustment, so screens that show the source document work.
        $sourceType = (new StockAdjustment)->getMorphClass();
        $sourceId = (int) (DB::table('stock_adjustments')->value('id') ?? 1);
        $user = DB::table('users')->value('id');
        $lotStart = (int) DB::table('lots')->max('id');
        $rows = [];
        foreach ($variants as $n => $variant) {
            $rows[] = ['lot_number' => sprintf('LOT-V-%06d', $n + 1), 'item_variant_id' => $variant, 'origin' => 'purchase', 'received_date' => now()->subYears(5)->toDateString(),
                'unit_cost' => mt_rand(50, 5000).'.0000', 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('lots', $rows);
        }
        $this->insert('lots', $rows, true);

        $perLot = max(2, intdiv($movements, max(1, count($variants))));
        $rows = [];
        $total = 0;
        foreach ($variants as $n => $variant) {
            $lot = $lotStart + $n + 1;
            $cost = mt_rand(50, 5000);
            $in = $perLot * 100;
            $dates = [];
            for ($m = 0; $m < $perLot; $m++) {
                $dates[] = $this->date(1825);
            }
            sort($dates);
            foreach ($dates as $m => $date) {
                $isIn = $m === 0;
                $qty = $isIn ? $in : mt_rand(1, 80);
                $rows[] = ['movement_date' => $date, 'item_variant_id' => $variant, 'status' => 'available', 'location_id' => $location, 'lot_id' => $lot,
                    'qty_in' => $isIn ? $qty : 0, 'qty_out' => $isIn ? 0 : $qty, 'unit_cost' => $cost.'.0000', 'total_cost' => ($qty * $cost).'.00',
                    'source_type' => $sourceType, 'source_id' => $sourceId, 'user_id' => $user, 'created_at' => $date];
                $total++;
                $this->insert('stock_movements', $rows);
            }
        }
        $this->insert('stock_movements', $rows, true);
        $this->log(count($variants).' lots, '.$total.' stock movements');
    }

    private function payroll(int $employees, int $months): void
    {
        $partyStart = (int) DB::table('parties')->max('id');
        $rows = [];
        for ($i = 1; $i <= $employees; $i++) {
            $rows[] = ['name' => 'Volume employee '.$i, 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('parties', $rows);
        }
        $this->insert('parties', $rows, true);
        $parties = DB::table('parties')->where('id', '>', $partyStart)->orderBy('id')->pluck('id')->all();
        $start = (int) DB::table('employees')->max('id');
        $rows = [];
        foreach ($parties as $n => $party) {
            $rows[] = ['party_id' => $party, 'code' => sprintf('PE-%04d', $n + 1), 'name' => 'Volume employee '.($n + 1), 'employee_type' => Employee::TYPE_SALARY,
                'join_date' => now()->subYears(6)->toDateString(), 'monthly_salary' => mt_rand(30, 200).'000.00', 'is_active' => true, 'created_at' => $this->now, 'updated_at' => $this->now];
            $this->insert('employees', $rows);
        }
        $this->insert('employees', $rows, true);
        $ids = DB::table('employees')->where('id', '>', $start)->orderBy('id')->pluck('id')->all();
        $salaries = DB::table('employees')->whereIn('id', $ids)->pluck('monthly_salary', 'id')->all();

        $user = DB::table('users')->value('id');
        $lines = [];
        for ($m = $months; $m >= 1; $m--) {
            $month = now()->subMonthsNoOverflow($m)->startOfMonth()->toDateString();
            $runId = DB::table('payroll_runs')->insertGetId(['number' => 'PR-V-'.substr($month, 0, 7), 'status' => 'draft', 'created_by' => $user, 'month' => $month,
                'employee_type' => Employee::TYPE_SALARY, 'total_net' => Decimal::sum($salaries), 'created_at' => $this->now, 'updated_at' => $this->now]);
            foreach ($ids as $id) {
                $lines[] = ['payroll_run_id' => $runId, 'employee_id' => $id, 'month' => $month, 'employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => $salaries[$id],
                    'earnings' => $salaries[$id], 'net_payable' => $salaries[$id], 'created_at' => $this->now, 'updated_at' => $this->now];
                $this->insert('payroll_lines', $lines);
            }
        }
        $this->insert('payroll_lines', $lines, true);
        $this->log(count($ids).' employees, '.$months.' monthly payroll runs (draft)');
    }
}
