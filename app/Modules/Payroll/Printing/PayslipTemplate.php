<?php

namespace App\Modules\Payroll\Printing;

use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollLineItem;
use App\Support\Format;
use App\Support\Printing\Templates\TemplateType;
use Illuminate\Database\Eloquent\Model;

/** Salary slip for print templates (Y2); printing still needs salary.view. */
class PayslipTemplate extends TemplateType
{
    public function key(): string
    {
        return 'payslip';
    }

    public function label(): string
    {
        return 'Payslip';
    }

    public function permission(): string
    {
        return 'salary.view';
    }

    public function fields(): array
    {
        return ['month' => 'Month', 'code' => 'Employee code', 'department' => 'Department', 'designation' => 'Designation', 'days' => 'Days paid', 'bank' => 'Bank account'];
    }

    public function columns(): array
    {
        return ['description' => 'Description', 'amount' => 'Amount'];
    }

    public function defaultSignatures(): array
    {
        return ['Prepared by', 'Employee'];
    }

    public function data(Model $record): array
    {
        /** @var PayrollLine $l */
        $l = $record->loadMissing(['employee.department', 'employee.designation', 'items', 'run']);
        $e = $l->employee;

        return [
            'heading' => (string) __('Salary slip'), 'number' => $l->run->number, 'party' => [$e->name],
            'fields' => ['month' => $l->month->format('M Y'), 'code' => (string) $e->code, 'department' => (string) $e->department?->name, 'designation' => (string) $e->designation?->name,
                'days' => $l->days_paid !== null ? Format::qty($l->days_paid) : '', 'bank' => (string) ($e->iban ?: $e->bank_account_number)],
            'lines' => $l->items->map(fn (PayrollLineItem $i) => ['description' => $i->description, 'amount' => Format::money($i->amount)])->values()->all(),
            'totals' => ['Net pay' => Format::money($l->net_payable, base_currency())],
            'custom' => [],
        ];
    }

    public function sample(): array
    {
        return ['heading' => (string) __('Salary slip'), 'number' => 'PAYR-26-0003', 'party' => ['Ayesha Khan'],
            'fields' => ['month' => 'Mar 2026', 'code' => 'EMP-014', 'department' => 'Stitching', 'designation' => 'Supervisor', 'days' => '', 'bank' => 'PK56MEZN0001234567890123'],
            'lines' => [['description' => 'Basic salary', 'amount' => '60,000.00'], ['description' => 'Overtime', 'amount' => '4,500.00'], ['description' => 'Loan installment', 'amount' => '-5,000.00']],
            'totals' => ['Net pay' => base_currency().' 59,500.00'], 'custom' => []];
    }
}
