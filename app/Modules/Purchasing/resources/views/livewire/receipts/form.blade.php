<div>
    <x-page-header :title="$receipt ? 'Edit '.$receipt->number : 'Receive goods'" :description="$order->number.' · '.$order->vendor->name" />

    <form wire:submit="save" data-save-shortcut class="space-y-6">
<x-form-errors />
        <x-card class="max-w-4xl">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-date-input :label="__('Received date')" wire:model="receipt_date" required />
                <x-input :label="__('Vendor delivery note no.')" wire:model="vendor_delivery_note" />
                <x-input :label="__('Notes')" wire:model="notes" />
            </div>
        </x-card>

        <x-card :title="__('What arrived')" :description="__('Received = accepted + rejected. Leave received empty for lines that did not arrive.')" :padding="false">
            @if ($purchase_order_id)<x-scan-input class="border-b border-line px-4 py-3" />@endif
            <div class="relative overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-sunken text-xs uppercase text-subtle">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('Item') }}</th><th class="px-3 py-2 text-end">{{ __('Outstanding') }}</th>
                            <th class="px-3 py-2 text-end">{{ __('Received') }}</th><th class="px-3 py-2 text-end">{{ __('Rejected') }}</th><th class="px-3 py-2 text-end">{{ __('Accepted') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('Rejected goods') }}</th><th class="px-3 py-2 text-start">{{ __('Into') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($order->lines as $pl)
                            @php($l = $lines[$pl->id] ?? null)
                            @continue($l === null)
                            @php($over = is_numeric($l['accepted_qty']) && \App\Support\Decimal::compare($l['accepted_qty'], $limits[$pl->id]['allowed']) > 0)
                            <tr wire:key="gl-{{ $pl->id }}" class="align-top">
                                <td class="px-3 py-2">{{ $pl->variant->fullLabel() }}<div class="text-xs text-subtle">{{ $pl->unit->symbol }} · {{ __('ordered') }} @qty($pl->quantity)</div></td>
                                <td class="px-3 py-2 text-end tabular">@qty($limits[$pl->id]['outstanding'])</td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $pl->id }}.received_qty" aria-label="{{ __('Received') }}" x-on:input="$syncAccepted($el)" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></td>
                                <td class="px-3 py-2"><input type="number" step="any" min="0" wire:model.blur="lines.{{ $pl->id }}.rejected_qty" aria-label="{{ __('Rejected') }}" x-on:input="$syncAccepted($el)" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></td>
                                <td class="px-3 py-2">
                                    <input type="number" step="any" min="0" wire:model.blur="lines.{{ $pl->id }}.accepted_qty" aria-label="{{ __('Accepted') }}" class="w-24 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface">
                                    @error("lines.{$pl->id}.accepted_qty") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    @if ($over)
                                        <div class="mt-1 rounded bg-amber-50 p-2 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-300">
                                            {{ __('Above tolerance (max') }} @qty($limits[$pl->id]['allowed'])). {{ __('An authorised user must choose:') }}
                                            <select wire:model="lines.{{ $pl->id }}.over_receipt_action" aria-label="{{ __('Extra quantity decision') }}" class="mt-1 block w-full rounded border-0 py-1 text-xs ring-1 ring-amber-300 bg-surface">
                                                <option value="">{{ __('Choose…') }}</option>
                                                @foreach ($overActions as $k => $v) <option value="{{ $k }}">{{ $v }}</option> @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    @if (is_numeric($l['rejected_qty']) && (float) $l['rejected_qty'] > 0)
                                        <select wire:model="lines.{{ $pl->id }}.rejected_action" aria-label="{{ __('Rejected goods') }}" class="w-40 rounded-md border-0 py-1.5 text-xs ring-1 ring-line-strong bg-surface">
                                            <option value="return">{{ __('Return to vendor') }}</option><option value="keep">{{ __('Keep (Rejected status, we pay') }})</option>
                                        </select>
                                        <select wire:model="lines.{{ $pl->id }}.reject_reason_id" aria-label="{{ __('Reject reason') }}" class="mt-1 w-40 rounded-md border-0 py-1.5 text-xs ring-1 ring-line-strong bg-surface">
                                            <option value="">{{ __('Reason…') }}</option>@foreach ($reasons as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                                        </select>
                                        @error("lines.{$pl->id}.reject_reason_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    @else
                                        <span class="text-xs text-subtle">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    <select wire:model="lines.{{ $pl->id }}.location_id" aria-label="{{ __('Location') }}" class="w-36 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface">@foreach ($locations as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                    <select wire:model="lines.{{ $pl->id }}.stage_id" aria-label="{{ __('Stage') }}" class="mt-1 w-36 rounded-md border-0 py-1.5 text-xs ring-1 ring-line-strong bg-surface"><option value="">{{ __('No stage (store') }})</option>@foreach ($stages as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines') <p class="px-4 py-2 text-sm text-danger">{{ $message }}</p> @enderror
            <x-slot:footer>
                <x-button variant="secondary" :href="route('purchasing.orders.show', $order)">{{ __('Cancel') }}</x-button>
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save draft') }}</x-button>
            </x-slot:footer>
        </x-card>
    </form>
</div>
