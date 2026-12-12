<div>
    <x-page-header :title="'Payroll '.$run->monthLabel()" :description="$run->number.' · '.($run->department?->name ?? 'All departments').' · '.($run->employee_type ? \App\Modules\People\Models\Employee::TYPES[$run->employee_type] : 'all employee types')" />
    <div class="mb-6 flex flex-wrap items-center gap-2">
        <x-document-actions :document="$run" :print-route="$run->isDraft() ? null : route('payroll.runs.print', $run)" />
        @if ($run->isDraft())
            @can('payroll.edit') <x-button variant="secondary" wire:click="recalculate">{{ __('Recalculate') }}</x-button> @endcan
            @can('payroll.delete') <x-button variant="ghost" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete this draft payroll?') }}">{{ __('Delete') }}</x-button> @endcan
        @endif
    </div>

    @if (! $canSee)
        <x-card><p class="text-sm text-subtle">{{ __('Salary amounts are hidden. You need the salary permission to see them.') }}</p></x-card>
    @else
        <x-card :padding="false" :description="$run->isDraft() ? 'Nothing changes until the payroll is posted. Recalculate after changing attendance, wage work, loans or advances.' : null">
            <x-table :empty="__('No employees in this payroll.')">
                <x-slot:head>
                    <x-table.th>{{ __('Employee') }}</x-table.th><x-table.th align="right">{{ __('Salary / wages') }}</x-table.th><x-table.th align="right">{{ __('Overtime + allowances') }}</x-table.th>
                    <x-table.th align="right">{{ __('Attendance') }}</x-table.th><x-table.th align="right">{{ __('Tax + contrib.') }}</x-table.th><x-table.th align="right">{{ __('Fines') }}</x-table.th><x-table.th align="right">{{ __('Loan') }}</x-table.th><x-table.th align="right">{{ __('Advance') }}</x-table.th>
                    <x-table.th align="right">{{ __('Brought fwd') }}</x-table.th><x-table.th align="right">{{ __('Net payable') }}</x-table.th><x-table.th align="right">{{ __('Paid') }}</x-table.th><x-table.th></x-table.th>
                </x-slot:head>
                @foreach ($lines as $l)
                    <tr wire:key="pl-{{ $l->id }}">
                        <x-table.td>{{ $l->employee->name }}<div class="text-xs text-subtle">{{ $l->employee->code }} · {{ __(\App\Modules\People\Models\Employee::TYPES[$l->employee_type] ?? $l->employee_type) }}@if ($l->days_paid !== null) · {{ \App\Support\Format::qty($l->days_paid) }} {{ __('days') }}@endif</div></x-table.td>
                        <x-table.td align="right">@money(\App\Support\Decimal::add($l->earnings, $l->arrears))@if ((float) $l->arrears)<div class="text-xs text-subtle">{{ __('incl. arrears') }} @money($l->arrears)</div>@endif</x-table.td>
                        <x-table.td align="right">@money(\App\Support\Decimal::add($l->overtime, $l->allowances))</x-table.td>
                        <x-table.td align="right">@if ((float) $l->attendance_deduction)−@money($l->attendance_deduction)@endif @if ($l->deduction_override_reason)<div class="text-xs text-warning" title="{{ $l->deduction_override_reason }}">{{ __('edited') }}</div>@endif</x-table.td>
                        @php($statutoryDeduction = \App\Support\Decimal::add($l->income_tax, $l->employee_contributions))
                        <x-table.td align="right">@if (! \App\Support\Decimal::isZero($statutoryDeduction))−@money($statutoryDeduction)@endif</x-table.td>
                        <x-table.td align="right">@if ((float) $l->fines)−@money($l->fines)@endif</x-table.td>
                        <x-table.td align="right">@if ((float) $l->loan_installment)−@money($l->loan_installment)@endif</x-table.td>
                        <x-table.td align="right">@if ((float) $l->advance_deduction)−@money($l->advance_deduction)@endif</x-table.td>
                        <x-table.td align="right">@if ((float) $l->brought_forward)−@money($l->brought_forward)@endif</x-table.td>
                        <x-table.td align="right" class="font-semibold">@money($l->net_payable)@if ((float) $l->carried_forward)<div class="text-xs font-normal text-danger">{{ __('carries') }} @money($l->carried_forward)</div>@endif</x-table.td>
                        <x-table.td align="right">@if ($l->isPosted())@money($l->paid_amount)@endif</x-table.td>
                        <x-table.td class="whitespace-nowrap">
                            @if ($run->isDraft()) @can('payroll.edit') <x-button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $l->id }})" aria-label="{{ __('Edit line') }}" /> @endcan @endif
                            @if (! $run->isDraft()) @can('payroll.print') <a href="{{ route('payroll.runs.slip', [$run, $l]) }}" target="_blank" class="text-xs text-link hover:underline">{{ __('Slip') }}</a> @endcan @endif
                        </x-table.td>
                    </tr>
                    @if ($editing === $l->id)
                        <tr wire:key="pe-{{ $l->id }}"><x-table.td colspan="12">
                            <form wire:submit="saveLine" class="flex flex-wrap items-end gap-3 rounded-md bg-sunken p-3">
<x-form-errors />
                                <x-input :label="__('Allowances')" type="number" step="any" min="0" wire:model="allowances" />
                                <x-input :label="'Attendance deduction (calculated '.$l->calculated_attendance_deduction.')'" type="number" step="any" min="0" wire:model="attendance" />
                                <x-input :label="__('Reason (if the deduction changes)')" wire:model="reason" class="min-w-64 flex-1" />
                                <x-button type="submit" size="sm">{{ __('Save') }}</x-button>
                                <x-button size="sm" variant="ghost" wire:click="$set('editing', null)">{{ __('Close') }}</x-button>
                            </form>
                        </x-table.td></tr>
                    @endif
                @endforeach
                <tr class="font-semibold"><x-table.td colspan="9">{{ __('Total') }}</x-table.td><x-table.td align="right">@money($run->total_net)</x-table.td><x-table.td align="right">@if (! $run->isDraft())@money($run->total_paid)@endif</x-table.td><x-table.td></x-table.td></tr>
            </x-table>
        </x-card>
        @if ($run->isPosted() || in_array($run->status, ['partly_paid', 'paid'], true))
            <p class="mt-3 text-sm text-subtle">{{ __('Pay net amounts with a Payment to the employee, allocated to this payroll. One or several payments, from any cash or bank account.') }}</p>
        @endif
        @if ($pay && ($pay['banks'] || $pay['cash']['count']))
            @canany(['payroll.print', 'payroll.export'])
                <x-card :title="__('Pay by bank')" :description="__('Bank advice letter and transfer file for the amounts still to pay. Employees without an IBAN or account number, or paid in cash, are on the cash list.')" class="mt-6">
                    <form method="GET" target="_blank" class="space-y-4">
                        <div class="grid gap-4 sm:grid-cols-3">
                            <x-select name="account" :label="__('Pay from')" :options="$pay['accounts']->pluck('name', 'id')->all()" :placeholder="__('Not shown')" />
                            <x-input type="date" name="date" :label="__('Transfer date')" :value="now()->toDateString()" />
                        </div>
                        <table class="w-full text-sm">
                            <thead><tr class="text-xs text-subtle"><th class="py-1 text-start">{{ __('Bank') }}</th><th class="text-end">{{ __('Employees') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($pay['banks'] as $bank => $b)
                                    <tr wire:key="pay-{{ md5($bank) }}">
                                        <td class="py-2">{{ $bank }}</td><td class="text-end">{{ $b['count'] }}</td><td class="text-end">@money($b['total'])</td>
                                        <td class="space-x-2 text-end">
                                            @can('payroll.print')
                                                <button type="submit" name="bank" value="{{ $bank }}" formaction="{{ route('payroll.runs.bank-advice', $run) }}" class="text-xs text-link hover:underline">{{ __('Advice letter') }}</button>
                                            @endcan
                                            @can('payroll.export')
                                                @foreach ($pay['templates'] as $t)
                                                    @if (! $t->bank_match || str_contains(strtolower($bank), strtolower($t->bank_match)))
                                                        <button type="submit" name="bank" value="{{ $bank }}" formaction="{{ route('payroll.runs.bank-file', [$run, $t]) }}" class="text-xs text-link hover:underline">{{ $t->name }} ({{ strtoupper($t->format) }})</button>
                                                    @endif
                                                @endforeach
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                                @if ($pay['cash']['count'])
                                    <tr>
                                        <td class="py-2">{{ __('Cash') }}</td><td class="text-end">{{ $pay['cash']['count'] }}</td><td class="text-end">@money($pay['cash']['total'])</td>
                                        <td class="text-end">
                                            @can('payroll.print')
                                                <button type="submit" formaction="{{ route('payroll.runs.cash-sheet', $run) }}" class="text-xs text-link hover:underline">{{ __('Cash list') }}</button>
                                            @endcan
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                        @if ($pay['banks'])
                            @can('payroll.print')
                                <button type="submit" formaction="{{ route('payroll.runs.bank-advice', $run) }}" class="text-sm text-link hover:underline">{{ __('Advice letter for all banks') }}</button>
                            @endcan
                        @endif
                        @if ($pay['templates']->isEmpty())
                            <p class="text-xs text-subtle">{{ __('No transfer file layouts yet. Add one under Bank File Layouts.') }}</p>
                        @endif
                    </form>
                </x-card>
            @endcanany
        @endif
    @endif
    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card :title="__('Attachments')" class="xl:col-span-2"><livewire:core::shared.attachments :model="$run" :key="'a-'.$run->id" /></x-card>
        <div class="space-y-6">
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$run" :key="'n-'.$run->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$run" :key="'h-'.$run->id" /></x-card>
        </div>
    </div>
</div>
