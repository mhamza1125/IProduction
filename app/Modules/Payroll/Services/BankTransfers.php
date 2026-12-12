<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Models\Lookup;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Payroll\Models\BankFileTemplate;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Exports\SafeCell;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Salary by bank transfer (X2): from a posted payroll run, the lines still to
 * pay split into bank (grouped by the employee's bank) and cash. A bank advice
 * letter lists the bank lines; each bank gets a transfer file in its template's
 * layout. Employees without an IBAN or account number, or whose payment method
 * is cash, are paid in cash and listed separately.
 */
class BankTransfers
{
    public function isBankPaid(Employee $employee): bool
    {
        $method = $employee->payment_method_id ? strtolower((string) Lookup::query()->whereKey($employee->payment_method_id)->value('name')) : '';

        return $method !== 'cash' && (trim((string) $employee->iban) !== '' || trim((string) $employee->bank_account_number) !== '');
    }

    /**
     * Lines of a posted run with something still to pay.
     *
     * @return Collection<int, PayrollLine>
     */
    public function payableLines(PayrollRun $run): Collection
    {
        if (! $run->isPosted()) {
            throw new DocumentException('Post the payroll first.');
        }

        return $run->lines()->with('employee')->get()
            ->filter(fn (PayrollLine $l) => Decimal::compare(Decimal::sub($l->net_payable, $l->paid_amount), '0') > 0)
            ->sortBy(fn (PayrollLine $l) => $l->employee->name)->values();
    }

    /**
     * @return array{banks: Collection<string, Collection<int, PayrollLine>>, cash: Collection<int, PayrollLine>}
     */
    public function split(PayrollRun $run): array
    {
        $lines = $this->payableLines($run);
        [$bank, $cash] = $lines->partition(fn (PayrollLine $l) => $this->isBankPaid($l->employee));

        return ['banks' => $bank->toBase()->groupBy(fn (PayrollLine $l) => trim((string) $l->employee->bank_name) ?: (string) __('Bank not given')), 'cash' => $cash->toBase()->values()];
    }

    public static function amountDue(PayrollLine $line): string
    {
        return Decimal::sub($line->net_payable, $line->paid_amount);
    }

    /**
     * The transfer file rows for one bank (or every bank when $bank is null), header first when the template has one.
     *
     * @return list<list<string>>
     */
    public function rows(PayrollRun $run, BankFileTemplate $template, ?string $bank, CarbonInterface $payDate, ?MoneyAccount $debit): array
    {
        $lines = $this->split($run)['banks'];
        $lines = $bank === null ? $lines->flatten(1) : $lines->get($bank, collect());
        if ($template->bank_match) {
            $lines = $lines->filter(fn (PayrollLine $l) => str_contains(strtolower((string) $l->employee->bank_name), strtolower((string) $template->bank_match)));
        }
        $out = $template->include_header ? [array_map(fn ($c) => (string) $c['header'], $template->columns)] : [];
        $taxKey = (regional()->pack()->taxIdFields('employee')[0] ?? null)?->key;
        $narration = strtr((string) $template->narration, ['{month}' => $run->monthLabel(), '{run}' => $run->number]);
        $serial = 0;
        foreach ($lines->values() as $line) {
            $e = $line->employee;
            $serial++;
            $out[] = array_map(fn ($c) => (string) SafeCell::value((string) match ($c['field']) {
                'employee_code' => $e->code, 'employee_name' => $e->name, 'account_title' => $e->bank_account_title ?: $e->name,
                'account_number' => $e->bank_account_number, 'iban' => $e->iban, 'account_or_iban' => $e->iban ?: $e->bank_account_number,
                'bank_name' => $e->bank_name, 'bank_branch' => $e->bank_branch, 'tax_id' => $taxKey ? ($e->tax_ids[$taxKey] ?? '') : '',
                'amount' => $this->amount(self::amountDue($line), $template), 'payment_date' => $payDate->format($template->date_format),
                'month' => $run->monthLabel(), 'run_number' => $run->number, 'debit_account' => $debit ? ($debit->iban ?: $debit->account_number) : '',
                'narration' => $narration, 'serial' => (string) $serial, 'fixed' => (string) ($c['value'] ?? ''), default => '',
            }), $template->columns);
        }

        return $out;
    }

    public function amount(string $amount, BankFileTemplate $template): string
    {
        $text = (string) BigDecimal::of($amount)->toScale($template->amount_decimals, RoundingMode::HalfUp);

        return $template->decimal_mark === ',' ? str_replace('.', ',', $text) : $text;
    }

    /**
     * CSV text for the rows (quoted when needed).
     *
     * @param  list<list<string>>  $rows
     */
    public function csv(array $rows, BankFileTemplate $template): string
    {
        $delimiter = $template->delimiter === 'tab' ? "\t" : $template->delimiter;
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row, $delimiter, '"', '');
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
