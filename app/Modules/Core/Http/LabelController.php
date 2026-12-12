<?php

namespace App\Modules\Core\Http;

use App\Support\Barcodes\Barcodes;
use App\Support\Barcodes\Labels;
use App\Support\Printing\Printer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prints labels: ?template=ID&ids=1,2,3&copies=2 (&pdf=1 for the PDF).
 * Needs labels.print and the permission to view the records.
 */
class LabelController
{
    public function __invoke(Request $request, Labels $labels, Barcodes $barcodes, Printer $printer): Response
    {
        $template = $labels->template((int) $request->query('template')) ?? abort(404);
        $entity = $labels->entities()[$template->entity] ?? abort(404);
        abort_unless($request->user()?->can($entity['permission']), 403);
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))));
        abort_if($ids === [] || count($ids) > 500, 422, 'Choose between 1 and 500 records.');

        $items = $labels->build($template, $ids, (int) $request->query('copies', '1'));
        $pt = fn ($mm) => (float) $mm * 72 / 25.4;
        $paper = $template->layout === 'roll' ? [0.0, 0.0, $pt($template->width_mm), $pt($template->height_mm)] : 'a4';

        return $printer->respond($request, 'core::print.labels', [
            'template' => $template, 'labels' => $items,
            'images' => collect($items)->pluck('code')->unique()->mapWithKeys(fn ($c) => [$c => $barcodes->dataUri($template->barcode, $c, 30)])->all(),
        ], 'labels-'.$template->entity, 'portrait', $paper);
    }
}
