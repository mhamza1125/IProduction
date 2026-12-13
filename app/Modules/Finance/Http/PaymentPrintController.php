<?php

namespace App\Modules\Finance\Http;

use App\Modules\Finance\Models\Payment;
use App\Support\Printing\Printer;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentPrintController
{
    public function __invoke(Request $request, Payment $payment, Printer $printer): Response
    {
        // A designed print template (Y2), when chosen or set as the default.
        if ($designed = app(PrintTemplates::class)->respond($request, 'payment', $payment)) {
            return $designed;
        }

        return $printer->respond($request, 'finance::print.payment', [
            'payment' => $payment->load(['payee', 'expenseAccount', 'moneyAccount', 'method', 'allocations.allocatable']),
        ], $payment->number);
    }
}
