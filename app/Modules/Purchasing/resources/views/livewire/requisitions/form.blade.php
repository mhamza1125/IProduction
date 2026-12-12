<div>
    <x-page-header :title="$requisition ? __('Edit :number', ['number' => $requisition->number]) : __('New requisition')" :description="__('Items the store or production needs. Once approved, Purchasing orders them from vendors.')" />

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-5xl">
            <div class="grid gap-4 sm:grid-cols-4">
                <x-date-input :label="__('Date')" wire:model="requisition_date" required />
                <x-date-input :label="__('Required by')" wire:model="required_date" />
                <x-select :label="__('Department')" wire:model="department_id" :options="$departments" :placeholder="__('None')" />
                <div></div>
                <x-select :label="__('For sales order')" wire:model="sales_order_id" :options="$orders" :placeholder="__('None')" />
                <x-select :label="__('For PTC')" wire:model="ptc_id" :options="$ptcs" :placeholder="__('None')" />
                <x-input :label="__('Reason')" wire:model="reason" required class="sm:col-span-2" />
            </div>
        </x-card>

        <x-card :title="__('Items')" :padding="false">
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Item') }}</th><th class="px-3 py-2 text-end">{{ __('Qty') }}</th><th class="px-3 py-2 text-start">{{ __('Unit') }}</th>
                            @if ($canCost)<th class="px-3 py-2 text-end">{{ __('Estimated rate') }}</th>@endif
                            <th class="px-3 py-2 text-start">{{ __('Required by') }}</th><th class="px-3 py-2 text-start">{{ __('Suggested vendor') }}</th><th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($lines as $i => $line)
                            <tr wire:key="prl-{{ $i }}" class="align-top">
                                <td class="px-3 py-2">
                                    <select wire:model.live="lines.{{ $i }}.item_variant_id" aria-label="{{ __('Item') }}" class="w-72 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">
                                        <option value="">{{ __('Choose…') }}</option>
                                        @foreach ($variants as $v)<option value="{{ $v->id }}">{{ $v->sku }} · {{ $v->item->name }}</option>@endforeach
                                    </select>
                                    @error("lines.$i.item_variant_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    <input type="text" wire:model="lines.{{ $i }}.description" placeholder="{{ __('Description (optional)') }}" aria-label="{{ __('Description') }}" class="mt-1 block w-72 rounded-md border-0 py-1 text-xs ring-1 ring-line bg-surface">
                                </td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.quantity" aria-label="{{ __('Quantity') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.quantity") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.unit_id" aria-label="{{ __('Unit') }}" class="w-24 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"><option value=""></option>@foreach ($units as $id => $s)<option value="{{ $id }}">{{ $s }}</option>@endforeach</select>@error("lines.$i.unit_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                @if ($canCost)
                                    <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model="lines.{{ $i }}.estimated_rate" aria-label="{{ __('Estimated rate') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">@error("lines.$i.estimated_rate") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror</td>
                                @endif
                                <td class="px-3 py-2"><x-date-input wire:model="lines.{{ $i }}.required_date" class="w-32" /></td>
                                <td class="px-3 py-2"><select wire:model="lines.{{ $i }}.preferred_vendor_id" aria-label="{{ __('Suggested vendor') }}" class="w-48 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"><option value="">—</option>@foreach ($vendors as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                                <td class="px-3 py-2 text-end"><button type="button" wire:click="removeLine({{ $i }})" class="p-1 text-subtle hover:text-danger" aria-label="{{ __('Remove') }}"><x-icon name="trash" class="size-4" /></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" size="sm" wire:click="addLine" icon="plus" class="me-auto">{{ __('Add line') }}</x-button>
                <x-button variant="secondary" :href="$requisition ? route('purchasing.requisitions.show', $requisition) : route('purchasing.requisitions.index')">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save draft') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
