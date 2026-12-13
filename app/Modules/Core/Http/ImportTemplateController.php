<?php

namespace App\Modules\Core\Http;

use App\Support\Exports\ArrayExport;
use App\Support\Imports\MasterImports;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The CSV or Excel template of an import type: headings and one example row. */
class ImportTemplateController
{
    public function __invoke(string $type, string $format, MasterImports $imports): BinaryFileResponse
    {
        $available = $imports->available();
        abort_unless(isset($available[$type]), 404);
        $t = $available[$type];
        $headings = array_keys(app(MasterImports::class)->columns($t));

        return Excel::download(new ArrayExport($headings, [array_values(array_replace(array_fill_keys($headings, ''), $t->example()))]),
            "{$type}-template.{$format}", $format === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX);
    }
}
