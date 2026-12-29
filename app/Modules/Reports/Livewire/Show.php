<?php

namespace App\Modules\Reports\Livewire;

use App\Modules\Reports\Services\Reports;
use App\Modules\Reports\Support\Report;
use App\Modules\Reports\Support\ReportFormatter;
use App\Support\Exports\RowsExport;
use App\Support\Security\Throttle;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class Show extends Component
{
    use WithPagination;

    #[Locked]
    public string $key = '';

    /** @var array<string, string|null> */
    #[Url(as: 'f')]
    public array $filters = [];

    public function mount(string $key, Reports $reports): void
    {
        $report = $reports->find($key) ?? abort(404);
        abort_unless($reports->allowed($report, auth()->user()), 403);
        $this->key = $key;
        $this->filters = array_merge($report->defaults(), array_intersect_key($this->filters, $report->defaults()));
    }

    private function report(): Report
    {
        return app(Reports::class)->find($this->key) ?? abort(404);
    }

    public function updatedFilters(): void
    {
        // Each filter change builds the report again: limit how fast one report runs.
        Throttle::hit('reports', $this->key);
        $this->resetPage();
    }

    public function export(string $format = 'xlsx'): BinaryFileResponse
    {
        $this->authorize('reports.export');
        Throttle::hit('exports', 'report:'.$this->key);
        $report = $this->report();
        abort_unless(app(Reports::class)->allowed($report, auth()->user()), 403);
        $columns = $report->columns();
        $rows = $report->rows($this->filters)->map(fn ($r) => array_map(fn ($c) => ReportFormatter::plain($c, $r), $columns))->values()->all();
        $csv = $format === 'csv';

        return Excel::download(new RowsExport(array_map(fn ($c) => $c->label, $columns), $rows), str($report->title())->slug().'-'.now()->format('Y-m-d').($csv ? '.csv' : '.xlsx'),
            $csv ? ExcelWriter::CSV : ExcelWriter::XLSX);
    }

    /**
     * The report's rows, kept for a few minutes per user, filters and data version, so turning a
     * page does not rebuild every row. Anything posted or changed (a journal, a stock movement, a
     * document change in the activity log) gives a new version, so the rows are never stale.
     *
     * @return Collection<int, array<mixed>>
     */
    private function cachedRows(Report $report): Collection
    {
        $version = implode('.', [
            DB::table('activity_log')->max('id') ?? 0, DB::table('journals')->max('id') ?? 0, DB::table('stock_movements')->max('id') ?? 0,
        ]);
        $key = 'report-rows:'.$this->key.':'.auth()->id().':'.md5((string) json_encode($this->filters)).':'.$version;
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return collect($cached);
        }
        $rows = $report->rows($this->filters);
        // The cache holds plain values only (config cache.serializable_classes is false), so rows
        // holding objects, and very large results, are built again each time.
        if ($rows->count() <= 5000 && self::plain($rows->all())) {
            Cache::put($key, $rows->all(), now()->addMinutes(10));
        }

        return $rows;
    }

    /** True when the value holds only scalars, nulls and arrays of them. */
    private static function plain(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $v) {
                if (! self::plain($v)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    public function render(): View
    {
        $report = $this->report();
        $rows = $this->cachedRows($report);
        $page = $this->getPage();
        $perPage = 50;

        return view('reports::livewire.show', [
            'report' => $report,
            'columns' => $report->columns(),
            'rows' => new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page),
            'totals' => $report->totals($rows),
            'filterDefs' => $report->filters(),
        ])->title($report->title());
    }
}
