<?php

namespace App\Modules\Core\Http;

use App\Modules\Core\Models\PrintTemplate;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Live preview with sample data, and template export as a file (Y2). */
class PrintTemplateController
{
    public function preview(Request $request, PrintTemplates $templates): Response
    {
        $key = (string) $request->query('type');
        $type = $templates->type($templates->has($key) ? $key : (string) array_key_first($templates->types()));
        $raw = json_decode((string) base64_decode((string) $request->query('s', ''), true), true);
        $settings = $templates->normalise($type, is_array($raw) ? $raw : $templates->defaults($type));
        $data = $type->sample();

        return response()->view('print.designed', $templates->viewData($type, $settings, $data) + ['title' => __('Preview'), 'forPdf' => false, 'preview' => true]);
    }

    public function export(PrintTemplate $template, PrintTemplates $templates): Response
    {
        activity('settings')->performedOn($template)->event('exported')->log('Exported print template');

        return response()->streamDownload(fn () => print (json_encode($templates->export($template), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            str($template->type.'-'.$template->name)->slug().'.json', ['Content-Type' => 'application/json']);
    }
}
