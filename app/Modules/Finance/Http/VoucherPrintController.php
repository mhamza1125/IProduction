<?php

namespace App\Modules\Finance\Http;

use App\Models\User;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalVoucher;
use App\Modules\Finance\Models\Receipt;
use App\Support\Printing\Printer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VoucherPrintController
{
    public function receipt(Request $request, Receipt $receipt, Printer $printer): Response
    {
        abort_if($receipt->isDraft(), 403, 'Approve the receipt before printing it.');

        return $printer->respond($request, 'finance::print.receipt', ['receipt' => $receipt->load(['customer', 'moneyAccount', 'deductions.account', 'allocations.receivable'])], $receipt->number);
    }

    /** Any journal that is a voucher (CPV, BPV, CRV, BRV, CV, JV), with the amount in words and signatures. */
    public function journal(Request $request, Journal $journal, Printer $printer): Response
    {
        abort_if($journal->voucher_number === null, 404);
        // A contra conversion has two journals (one per currency) under one voucher number.
        $journals = Journal::query()->where('voucher_number', $journal->voucher_number)->where('voucher_type', $journal->voucher_type)
            ->with(['lines.account', 'lines.moneyAccount', 'lines.ledgerable', 'source'])->orderBy('id')->get();
        $creator = User::query()->find($journal->created_by);

        return $printer->respond($request, 'finance::print.voucher', ['journal' => $journal, 'journals' => $journals, 'preparedBy' => $creator?->name], $journal->voucher_number);
    }

    public function voucher(Request $request, JournalVoucher $voucher, Printer $printer): Response
    {
        abort_if($voucher->isDraft(), 403, 'Approve the voucher before printing it.');

        return $printer->respond($request, 'finance::print.journal-voucher', ['voucher' => $voucher->load(['lines.account', 'lines.moneyAccount', 'lines.party'])], $voucher->number);
    }
}
