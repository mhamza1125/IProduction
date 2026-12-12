<?php

namespace App\Modules\Payroll\Livewire\Settlements;

use App\Modules\Payroll\Models\FinalSettlement;
use App\Support\Format;
use App\Support\Livewire\DocumentList;
use Illuminate\Database\Eloquent\Builder;

/** Final settlements (P26). */
class Index extends DocumentList
{
    protected function baseQuery(): Builder
    {
        return FinalSettlement::query()->with('employee');
    }

    protected function searchUsing(Builder $query, string $like): void
    {
        $query->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('code', 'like', $like));
    }

    protected function searchPlaceholder(): string
    {
        return 'Search number, employee…';
    }

    protected function dateColumn(): string
    {
        return 'exit_date';
    }

    protected function permission(): string
    {
        return 'final_settlements';
    }

    protected function title(): string
    {
        return 'Final settlements';
    }

    protected function description(): string
    {
        return 'What an employee is paid or owes when they leave: last days\' pay, leave encashment, gratuity, less loans, advances and other recoveries.';
    }

    protected function showRoute(): string
    {
        return 'payroll.settlements.show';
    }

    protected function createRoute(): ?string
    {
        return 'payroll.settlements.create';
    }

    protected function statuses(): array
    {
        return ['draft', 'approved', 'posted', 'cancelled'];
    }

    /** @return array<string, callable(FinalSettlement): string> */
    protected function columns(): array
    {
        return [
            'Employee' => fn (FinalSettlement $s) => $s->employee->name,
            'Exit' => fn (FinalSettlement $s) => Format::date($s->exit_date),
            'Reason' => fn (FinalSettlement $s) => FinalSettlement::REASONS[$s->exit_reason] ?? $s->exit_reason,
            'Net' => fn (FinalSettlement $s) => auth()->user()?->can('salary.view') ? Format::money($s->net_payable) : '•••',
            'Paid' => fn (FinalSettlement $s) => $s->isPosted() && auth()->user()?->can('salary.view') ? Format::money($s->paid_amount) : '',
        ];
    }

    protected function rightAligned(): array
    {
        return ['Net', 'Paid'];
    }
}
