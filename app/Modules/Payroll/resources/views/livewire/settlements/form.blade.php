<div>
    <x-page-header :title="$settlement ? 'Edit '.$settlement->number : __('New final settlement')" :description="__('Worked out from the pay history, leave balances, loans and advances. Posting marks the employee as left; the net is paid with a normal payment.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select :label="__('Employee')" wire:model.live="employee_id" :options="$employees" :placeholder="__('Choose…')" required />
                <x-date-input :label="__('Exit date (last working day)')" wire:model.live="exit_date" required />
                <x-select :label="__('Reason')" wire:model="exit_reason" :options="$reasons" required />
                <x-input :label="__('Notice period short by (days)')" type="number" step="0.5" min="0" wire:model.live.debounce.500ms="notice_short_days" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-2" />
            </div>
        </x-card>

        <x-card :title="__('Other additions and deductions')">
            <div class="space-y-2">
                @foreach ($manual as $i => $m)
                    <div class="grid gap-2 sm:grid-cols-6" wire:key="m-{{ $i }}">
                        <span class="self-center text-sm text-muted">{{ $m['kind'] === 'deduction' ? __('Deduction') : __('Addition') }}</span>
                        <x-input :label="__('Description')" wire:model="manual.{{ $i }}.description" class="sm:col-span-3" />
                        <x-input :label="__('Amount')" type="number" step="0.01" min="0" wire:model.live.debounce.500ms="manual.{{ $i }}.amount" />
                        <x-button type="button" variant="ghost" size="sm" icon="trash" wire:click="removeLine({{ $i }})" class="self-end">{{ __('Remove') }}</x-button>
                    </div>
                @endforeach
            </div>
            <div class="mt-3 flex gap-2">
                <x-button type="button" variant="secondary" size="sm" icon="plus" wire:click="addLine('addition')">{{ __('Add addition') }}</x-button>
                <x-button type="button" variant="secondary" size="sm" icon="plus" wire:click="addLine('deduction')">{{ __('Add deduction') }}</x-button>
            </div>
        </x-card>

        @if ($preview)
            <x-card :title="__('Preview')" :padding="false">
                <x-table>
                    @foreach ($preview['lines'] as $l)
                        <tr><x-table.td>{{ __(\App\Modules\Payroll\Models\FinalSettlement::KINDS[$l['kind']] ?? $l['kind']) }}: {{ $l['description'] }}</x-table.td><x-table.td align="right">@money($l['amount'])</x-table.td></tr>
                    @endforeach
                    <tr class="font-semibold"><x-table.td>{{ __('Net payable') }} · {{ __(':y years of service', ['y' => \App\Support\Format::qty($preview['service_years'])]) }}</x-table.td><x-table.td align="right">@money($preview['net_payable'], base_currency())</x-table.td></tr>
                </x-table>
            </x-card>
        @endif

        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$settlement ? route('payroll.settlements.show', $settlement) : route('payroll.settlements.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
