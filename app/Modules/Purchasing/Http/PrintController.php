<?php

namespace App\Modules\Purchasing\Http;

use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\VendorBill;
use App\Support\Printing\Printer;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrintController
{
    public function order(Request $request, PurchaseOrder $order, Printer $printer): Response
    {
        abort_if($order->isDraft(), 403, 'Approve the order before printing it.');

        // A designed print template (Y2), when chosen or set as the default.
        if ($designed = app(PrintTemplates::class)->respond($request, 'purchase_order', $order)) {
            return $designed;
        }

        return $printer->respond($request, 'purchasing::print.order', [
            'order' => $order->load(['vendor', 'lines.variant.item', 'lines.unit']),
        ], $order->number);
    }

    public function bill(Request $request, VendorBill $bill, Printer $printer): Response
    {
        abort_if($bill->isDraft(), 403, 'Approve the bill before printing it.');

        return $printer->respond($request, 'purchasing::print.bill', [
            'bill' => $bill->load(['vendor', 'lines.variant.item.stockUnit', 'lines.receiptLine.receipt', 'lines.account']),
        ], $bill->number);
    }

    public function receipt(Request $request, GoodsReceipt $receipt, Printer $printer): Response
    {
        // A designed print template (Y2), when chosen or set as the default.
        if ($designed = app(PrintTemplates::class)->respond($request, 'goods_receipt', $receipt)) {
            return $designed;
        }

        return $printer->respond($request, 'purchasing::print.receipt', [
            'receipt' => $receipt->load(['vendor', 'order', 'lines.variant.item', 'lines.orderLine.unit', 'lines.lot', 'lines.location', 'receiver']),
        ], $receipt->number);
    }

    public function return(Request $request, PurchaseReturn $return, Printer $printer): Response
    {
        return $printer->respond($request, 'purchasing::print.return', [
            'return' => $return->load(['vendor', 'receipt', 'lines.variant.item.stockUnit', 'lines.lot']),
        ], $return->number);
    }
}
