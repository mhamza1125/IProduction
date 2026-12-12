<?php

namespace App\Modules\Payroll\Http;

use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Payroll\Models\BankFileTemplate;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankTransfers;
use App\Support\Decimal;
use App\Support\Exports\RowsExport;
use App\Support\Printing\Printer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** Bank advice letter, transfer files per bank and the cash list for a posted payroll (X2). */
class BankTransferController
{
    private function guard(Request $request, PayrollRun $run): void
    {
        abort_unless($request->user()?->can('salary.view'), 403);
        abort_unless($run->isPosted(), 403, 'Post the payroll first.');
    }

    private function payDate(Request $request): Carbon
    {
        $date = (string) $request->query('date', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? Carbon::parse($date) : now();
    }

    private function debitAccount(Request $request): ?MoneyAccount
    {
        return $request->integer('account') ? MoneyAccount::query()->where('type', MoneyAccount::BANK)->find($request->integer('account')) : null;
    }

    public function advice(Request $request, PayrollRun $run, Printer $printer, BankTransfers $transfers): Response
    {
        $this->guard($request, $run);
        $split = $transfers->split($run);
        $bank = $request->query('bank');
        $groups = is_string($bank) && $bank !== '' ? $split['banks']->only([$bank]) : $split['banks'];
        $lines = $groups->flatten(1);
        activity('payroll')->performedOn($run)->event('exported')->withProperties(['bank' => $bank])->log('Printed bank advice');

        return $printer->respond($request, 'payroll::print.bank-advice', [
            'run' => $run, 'groups' => $groups, 'total' => Decimal::sum($lines->map(fn ($l) => BankTransfers::amountDue($l))),
            'count' => $lines->count(), 'account' => $this->debitAccount($request), 'date' => $this->payDate($request),
        ], 'Bank advice '.$run->number);
    }

    public function cash(Request $request, PayrollRun $run, Printer $printer, BankTransfers $transfers): Response
    {
        $this->guard($request, $run);
        $cash = $transfers->split($run)['cash'];

        return $printer->respond($request, 'payroll::print.cash-sheet', ['run' => $run, 'lines' => $cash,
            'total' => Decimal::sum($cash->map(fn ($l) => BankTransfers::amountDue($l)))], 'Cash salaries '.$run->number);
    }

    public function file(Request $request, PayrollRun $run, BankFileTemplate $template, BankTransfers $transfers): Response
    {
        $this->guard($request, $run);
        abort_unless($template->is_active, 404);
        $bank = $request->query('bank');
        $rows = $transfers->rows($run, $template, is_string($bank) && $bank !== '' ? $bank : null, $this->payDate($request), $this->debitAccount($request));
        activity('payroll')->performedOn($run)->event('exported')->withProperties(['template' => $template->name, 'bank' => $bank, 'rows' => count($rows)])->log('Downloaded bank transfer file');
        $name = str($template->name.'-'.$run->number)->slug();

        if ($template->format === 'xlsx') {
            $headings = $template->include_header ? array_shift($rows) : [];

            return Excel::download(new RowsExport($headings ?? [], $rows), $name.'.xlsx', ExcelWriter::XLSX);
        }

        return response($transfers->csv($rows, $template), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
        ]);
    }
}
