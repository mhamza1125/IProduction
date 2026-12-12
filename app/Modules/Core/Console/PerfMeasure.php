<?php

namespace App\Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Times screens and reports the way a browser opens them (P19): each URL is
 * handled by the HTTP kernel as a signed-in user, once to warm up and then
 * --runs times; the median time and the query count are reported as a
 * Markdown table. Use it on the *_perf database (perf:seed).
 */
class PerfMeasure extends Command
{
    protected $signature = 'perf:measure {--user=admin@example.com : Email of the user to measure as}
        {--runs=3} {--url=* : URLs to measure (default: the standard list)}';

    /** Targets (P19): screens under 1 s, reports under 5 s on the volume data. */
    public const TARGET_SCREEN_MS = 1000;

    public const TARGET_REPORT_MS = 5000;

    protected $description = 'Time screens and reports and count their queries';

    /** The standard list: the heaviest screens and reports, with typical filters. */
    public const URLS = [
        'Items' => '/catalog/items',
        'Items (search)' => '/catalog/items?q=Volume+item+12',
        'Variants' => '/catalog/variants',
        'Stock on hand' => '/inventory/stock',
        'Stock movements' => '/inventory/movements',
        'Stock movements (search + dates)' => '/inventory/movements?q=PV-00012&from=01-01-2025&to=31-12-2025',
        'Lots' => '/inventory/lots',
        'Customers' => '/customers',
        'Sales orders' => '/sales/orders',
        'Sales orders (search + dates)' => '/sales/orders?q=SO-V-0001&from=01-01-2024&to=31-12-2024',
        'Sales planning' => '/sales/planning',
        'Invoices' => '/sales/invoices',
        'Journals' => '/finance/journals',
        'GL accounts' => '/finance/accounts',
        'Employees' => '/employees',
        'Payroll runs' => '/hr/payroll',
        'Dashboard' => '/dashboard',
        'Report: trial balance' => '/reports/trial-balance',
        'Report: profit and loss' => '/reports/profit-and-loss',
        'Report: balance sheet' => '/reports/balance-sheet',
        'Report: cash flow' => '/reports/cash-flow',
        'Report: party balances' => '/reports/party-balances',
        'Report: receivables (aging)' => '/reports/receivables',
        'Report: customer sales' => '/reports/customer-sales',
        'Report: order progress' => '/reports/order-progress',
        'Report: stock summary' => '/reports/stock-summary',
        'Report: low stock' => '/reports/low-stock',
        'Report: idle stock' => '/reports/idle-stock',
        'Report: stage stock' => '/reports/stage-stock',
        'Report: daily activity' => '/reports/daily-activity',
        'Report: employee output' => '/reports/employee-output',
        'Report: PTC status' => '/reports/ptc-status',
        'Report: yield' => '/reports/yield',
    ];

    public function handle(Kernel $kernel): int
    {
        $user = User::query()->where('email', (string) $this->option('user'))->first();
        if ($user === null) {
            $this->error('No user '.$this->option('user'));

            return self::FAILURE;
        }
        $urls = $this->option('url') ? array_combine($this->option('url'), $this->option('url')) : self::URLS;
        $runs = max(1, (int) $this->option('runs'));

        $this->line('| Screen | Median ms | Queries | Status |');
        $this->line('|---|---:|---:|---|');
        foreach ($urls as $label => $url) {
            $samples = [];
            $status = 0;
            for ($i = 0; $i <= $runs; $i++) {
                $count = 0;
                DB::flushQueryLog();
                $listener = function () use (&$count) {
                    $count++;
                };
                DB::listen($listener);
                Auth::guard('web')->setUser($user);
                $request = Request::create($url, 'GET');
                $start = hrtime(true);
                $response = $kernel->handle($request);
                $ms = (hrtime(true) - $start) / 1e6;
                $kernel->terminate($request, $response);
                $status = $response->getStatusCode();
                if ($i > 0) { // the first run warms caches and compiled views
                    $samples[] = [$ms, $count];
                }
                app('events')->forget('Illuminate\Database\Events\QueryExecuted');
            }
            usort($samples, fn ($a, $b) => $a[0] <=> $b[0]);
            [$median, $queries] = $samples[intdiv(count($samples) - 1, 2)];
            $target = str_contains($url, '/reports/') ? self::TARGET_REPORT_MS : self::TARGET_SCREEN_MS;
            $flag = $median > $target ? ' **over target**' : '';
            $this->line(sprintf('| %s | %d%s | %d | %d |', $label, $median, $flag, $queries, $status));
        }

        return self::SUCCESS;
    }
}
