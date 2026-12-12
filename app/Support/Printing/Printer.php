<?php

namespace App\Support\Printing;

use App\Support\Security\Throttle;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a printable document as an HTML page (browser print) or a PDF download.
 *
 * In a controller, after checking "{resource}.print":
 *
 *   return app(Printer::class)->respond($request, 'sales::print.order', ['order' => $order], $order->number);
 *
 * The view extends the "print" layout (company header, footer text, signatures).
 * Add ?pdf=1 to the URL to download a PDF instead.
 */
class Printer
{
    /**
     * @param  array<string, mixed>  $data
     * @param  string|array{0: float, 1: float, 2: float, 3: float}  $paper  'a4' or a custom size in points (labels)
     */
    public function respond(Request $request, string $view, array $data, string $title, string $orientation = 'portrait', string|array $paper = 'a4'): Response
    {
        $data['title'] = $title;
        // Prints and PDFs are heavy to render: one document cannot be hammered (P16).
        if (($wait = Throttle::attempt('prints', $request->fullUrlWithoutQuery('pdf'))) !== null) {
            abort(429, Throttle::message($wait));
        }

        if ($request->boolean('pdf')) {
            return $this->pdf($view, $data, $orientation, $paper)->download($this->filename($title));
        }

        return response()->view($view, $data + ['forPdf' => false]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|array{0: float, 1: float, 2: float, 3: float}  $paper
     */
    public function pdf(string $view, array $data, string $orientation = 'portrait', string|array $paper = 'a4'): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, $data + ['forPdf' => true])
            ->setPaper($paper, $orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
    }

    private function filename(string $title): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', $title).'.pdf';
    }
}
