<div>
    <x-page-header :title="$conversion ? 'Edit '.$conversion->number : 'New currency conversion'" :description="'Foreign money leaves the foreign account and the '.base_currency().' you actually received enters the '.base_currency().' account. No exchange rate is needed; the effective rate is shown for information.'" />
    <form wire:submit="save" data-save-shortcut>
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-date-input :label="__('Date')" wire:model="conversion_date" required />
                <x-select :label="__('From (foreign account)')" wire:model.live="from_account_id" :options="$foreign" :placeholder="__('Choose…')" required :help="$balance !== null ? 'Balance '.\App\Support\Format::money($balance, $from?->currency_code) : null" />
                <x-input :label="'Amount converted'.($from ? ' ('.$from->currency_code.')' : '')" type="number" step="any" min="0" wire:model.blur="from_amount" required />
                <x-select :label="'To ('.base_currency().' account)'" wire:model="to_account_id" :options="$pkr" :placeholder="__('Choose…')" required />
                <x-input :label="base_currency().' received'" type="number" step="any" min="0" wire:model.blur="pkr_received" required />
                <x-input :label="'Deductions ('.base_currency().')'" type="number" step="any" min="0" wire:model.blur="deductions" />
                <x-select :label="__('Deduction head')" wire:model="deduction_account_id" :options="$heads" :placeholder="__('Bank charges')" />
                <x-input :label="__('Reference')" wire:model="reference" />
                <div class="text-sm"><span class="block font-medium text-muted">{{ __('Effective rate (information') }})</span><span class="mt-2 block text-lg font-semibold tabular">{{ $rate ?? '—' }}</span></div>
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
            </div>
            <div class="mt-6 flex justify-end gap-2">
                <x-button variant="ghost" :href="$conversion ? route('finance.conversions.show', $conversion) : route('finance.conversions.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit">{{ __('Save draft') }}</x-button>
            </div>
        </x-card>
    </form>
</div>
