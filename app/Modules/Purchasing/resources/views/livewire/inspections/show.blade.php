<div>
    <x-page-header :title="__('Inspection: :sku', ['sku' => $inspection->variant->sku])" :description="$inspection->variant->item->name" />
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if ($inspection->status === 'pending')
                @can('quality_inspections.create')
                    <form wire:submit="record" data-save-shortcut>
<x-form-errors />
                        <x-card :title="__('Record the result')">
                            <div class="grid gap-4 sm:grid-cols-4">
                                <x-date-input :label="__('Inspected on')" wire:model="inspected_on" required />
                                <x-input :label="__('Sample size')" type="number" step="any" min="0" wire:model="sample_size" />
                                <x-input :label="__('Accepted')" type="number" step="any" min="0" wire:model="accepted_qty" required />
                                <x-input :label="__('Rejected')" type="number" step="any" min="0" wire:model="rejected_qty" required />
                            </div>
                            <div class="mt-4">
                                <p class="mb-1 text-sm font-medium">{{ __('Rejection reasons') }}</p>
                                <div class="grid gap-2 sm:grid-cols-3">
                                    @forelse ($reasonOptions as $id => $name)
                                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="reasons" value="{{ $id }}" class="size-4 rounded border-line-strong bg-surface"> {{ $name }}</label>
                                    @empty
                                        <p class="text-sm text-subtle">{{ __('Add rejection reasons under Settings › Lookups.') }}</p>
                                    @endforelse
                                </div>
                            </div>
                            <x-textarea :label="__('Remarks')" wire:model="remarks" rows="2" class="mt-4" />
                            @can('purchase_returns.create')
                                <x-checkbox wire:model="create_return" :label="__('Prepare a purchase return to the vendor for the rejected quantity')" class="mt-3" />
                            @endcan
                            <x-slot:footer><x-button type="submit">{{ __('Record inspection') }}</x-button></x-slot:footer>
                        </x-card>
                    </form>
                @endcan
            @else
                <x-card :title="__('Result')">
                    <dl class="grid gap-3 sm:grid-cols-3">
                        <x-people::detail :label="__('Inspected on')" :value="\App\Support\Format::date($inspection->inspected_on)" />
                        <x-people::detail :label="__('Inspector')" :value="$inspection->inspector?->name" />
                        <x-people::detail :label="__('Sample size')" :value="$inspection->sample_size !== null ? \App\Support\Format::qty($inspection->sample_size) : null" />
                        <x-people::detail :label="__('Accepted')" :value="\App\Support\Format::qty($inspection->accepted_qty)" />
                        <x-people::detail :label="__('Rejected')" :value="\App\Support\Format::qty($inspection->rejected_qty)" />
                        <x-people::detail :label="__('Reasons')" :value="implode(', ', $reasonNames)" />
                        <x-people::detail :label="__('Remarks')" :value="$inspection->remarks" />
                    </dl>
                    @if ($inspection->purchaseReturn)
                        <p class="mt-3 text-sm">{{ __('Purchase return') }}: <a href="{{ route('purchasing.returns.show', $inspection->purchaseReturn) }}" wire:navigate class="font-mono text-link hover:underline">{{ $inspection->purchaseReturn->number }}</a> <x-status :status="$inspection->purchaseReturn->status" /></p>
                    @endif
                </x-card>
            @endif
            <x-card :title="__('Photos and reports')"><livewire:core::shared.attachments :model="$inspection" :key="'a-'.$inspection->id" /></x-card>
        </div>
        <div class="space-y-6">
            <x-card :title="__('Details')">
                <dl class="grid gap-3">
                    <x-people::detail :label="__('Goods receipt')" :value="$inspection->receipt->number" />
                    <x-people::detail :label="__('Received')" :value="\App\Support\Format::date($inspection->receipt->receipt_date)" />
                    <x-people::detail :label="__('Vendor')" :value="$inspection->vendor->name" />
                    <x-people::detail :label="__('Quantity')" :value="\App\Support\Format::qty($inspection->quantity)" />
                    <x-people::detail :label="__('Waiting at')" :value="$inspection->location->name" />
                    <x-people::detail :label="__('Accepted goods go to')" :value="$inspection->targetLocation->name" />
                    <x-people::detail :label="__('Status')" :value="$inspection->status === 'done' ? __('Done') : __('Pending')" />
                </dl>
            </x-card>
            <x-card :title="__('Notes')"><livewire:core::shared.notes :model="$inspection" :key="'n-'.$inspection->id" /></x-card>
            <x-card :title="__('History')"><livewire:core::shared.activity-history :model="$inspection" :key="'h-'.$inspection->id" /></x-card>
        </div>
    </div>
</div>
