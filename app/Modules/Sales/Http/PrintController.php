<?php

namespace App\Modules\Sales\Http;

use App\Modules\Core\Services\Settings;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Printing\Printer;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrintController
{
    public function order(Request $request, SalesOrder $order, Printer $printer): Response
    {
        abort_if($order->isDraft(), 403, 'Approve the order before printing it.');

        return $printer->respond($request, 'sales::print.order', ['order' => $order->load(['customer', 'lines.variant.item.stockUnit'])], $order->number);
    }

    /**
     * Proforma invoice: the order's lines and prices sent to the buyer before
     * shipment (often for an advance or a letter of credit). Drafts can be sent
     * for confirmation; cancelled orders cannot.
     */
    public function proforma(Request $request, SalesOrder $order, Printer $printer, Settings $settings): Response
    {
        abort_if($order->isCancelled(), 403, 'A cancelled order has no proforma invoice.');

        // A designed print template (Y2), when chosen or set as the default.
        if ($designed = app(PrintTemplates::class)->respond($request, 'proforma', $order)) {
            return $designed;
        }

        return $printer->respond($request, 'sales::print.proforma', [
            'order' => $order->load(['customer', 'lines.variant.item.stockUnit']),
            'validUntil' => now()->addDays(max(1, (int) $settings->get('sales.proforma_validity_days'))),
            'country' => regional()->country(),
        ], 'Proforma '.$order->number);
    }

    /** Quotation PDF (any status: revisions and expired ones can be reprinted). */
    public function quotation(Request $request, Quotation $quotation, Printer $printer): Response
    {
        return $printer->respond($request, 'sales::print.quotation', ['quote' => $quotation->load(['customer', 'lines.variant.item.stockUnit'])], $quotation->label());
    }
}
