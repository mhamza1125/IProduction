<div>
    <x-page-header :title="$landedCost ? 'Edit '.$landedCost->number : 'New landed cost'"
                   :description="__('Freight, delivery, customs duty, clearing and other charges paid for goods you received. They are added to those goods\' cost (and to what production made from them), not expensed.')" />
    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-date-input :label="__('Date')" wire:model="cost_date" required />
                <x-select :label="__('Payment')" wire:model.live="payment" :options="['payable' => 'Payable to a vendor (transporter, agent)', 'now' => 'Paid now']" />
                @if ($payment === 'now')
                    <x-select :label="__('Paid from')" wire:model="money_account_id" :options="$accounts" :placeholder="__('Choose…')" required />
                @else
                    <x-select :label="__('Payable to')" wire:model="vendor_id" :options="$vendors" :placeholder="__('Choose…')" required />
                @endif
                <x-select :label="__('Spread over the goods')" wire:model="method" :options="\App\Modules\Purchasing\Models\LandedCost::METHODS"
                          :help="__('By value: each line in proportion to its cost. By quantity: per unit received (use when the goods are similar).')" />
                <x-input :label="__('Reference (bill, bilty, GD number)')" wire:model="reference" />
                <x-textarea :label="__('Notes')" wire:model="notes" rows="2" class="lg:col-span-3" />
            </div>
        </x-card>

        <x-card :title="__('Charges')" :padding="false">
            <table class="min-w-full text-sm">
                <thead class="bg-sunken text-start text-xs font-medium uppercase tracking-wide text-subtle">
                    <tr><th class="px-3 py-2">{{ __('Charge') }}</th><th class="px-3 py-2">{{ __('Description') }}</th><th class="px-3 py-2 text-end">{{ __('Amount') }} ({{ base_currency() }})</th><th class="px-3 py-2"><span class="sr-only">{{ __('Remove') }}</span></th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($charges as $i => $c)
                        <tr wire:key="c-{{ $i }}">
                            <td class="px-3 py-2"><select wire:model="charges.{{ $i }}.charge_type" aria-label="{{ __('Charge') }}" class="rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong">@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></td>
                            <td class="px-3 py-2"><input wire:model="charges.{{ $i }}.description" aria-label="{{ __('Description') }}" class="w-full rounded-md border-0 bg-surface py-1.5 text-sm ring-1 ring-line-strong"></td>
                            <td class="px-3 py-2"><input type="number" step="0.01" min="0" wire:model="charges.{{ $i }}.amount" aria-label="{{ __('Amount') }}" class="w-32 rounded-md border-0 bg-surface py-1.5 text-end text-sm ring-1 ring-line-strong">
                                @error("charges.$i.amount")<div class="text-xs text-danger">{{ $message }}</div>@enderror</td>
                            <td class="px-3 py-2 text-end">@if (count($charges) > 1)<x-button size="sm" variant="ghost" wire:click="removeCharge({{ $i }})">{{ __('Remove') }}</x-button>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="border-t border-line px-3 py-2"><x-button size="sm" variant="secondary" wire:click="addCharge" icon="plus">{{ __('Add charge') }}</x-button></div>
        </x-card>

        <x-card :title="__('Goods receipts these charges are for')">
            <input wire:model.live.debounce.300ms="receiptSearch" placeholder="{{ __('Search receipt number…') }}" aria-label="{{ __('Search receipts') }}" class="mb-3 w-full max-w-xs rounded-md border-0 bg-surface py-2 text-sm ring-1 ring-line-strong">
            <div class="grid max-h-72 gap-1 overflow-y-auto">
                @forelse ($receipts as $r)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" value="{{ $r['id'] }}" wire:model="receipt_ids" class="rounded ring-line-strong"> <span class="font-mono">{{ $r['label'] }}</span></label>
                @empty
                    <p class="text-sm text-subtle">{{ __('No posted goods receipts in the last six months.') }}</p>
                @endforelse
            </div>
            @error('receipt_ids')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
        </x-card>

        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="$landedCost ? route('purchasing.landed-costs.show', $landedCost) : route('purchasing.landed-costs.index')">{{ __('Cancel') }}</x-button>
            <x-button type="submit">{{ __('Save draft') }}</x-button>
        </div>
    </form>
</div>
