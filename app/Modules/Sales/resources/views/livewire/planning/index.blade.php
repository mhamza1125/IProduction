<div>
    <x-page-header :title="__('Planning')" :description="__('Open order lines: reserve free stock, decide how to supply the rest, check materials and create purchase orders. Rejected and returned stock never counts; open POs count as incoming, not as stock.')" />

    <x-card :padding="false" class="mb-6">
        <div class="flex flex-wrap gap-3 border-b border-line px-4 py-3">
            <select wire:model.live="customer" aria-label="{{ __('Customer') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All customers') }}</option>@foreach ($customers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
            </select>
            @if ($orderId) <x-button size="sm" variant="ghost" wire:click="$set('orderId', null)">{{ __('Show all orders') }}</x-button> @endif
        </div>
        <x-table :empty="__('No open order lines.')">
            <x-slot:head>
                <x-table.th>{{ __('Order') }}</x-table.th><x-table.th>{{ __('Customer') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th>{{ __('Due') }}</x-table.th>
                <x-table.th align="right">{{ __('Required') }}</x-table.th><x-table.th align="right">{{ __('Free') }}</x-table.th><x-table.th align="right">{{ __('Reserved') }}</x-table.th>
                <x-table.th align="right">{{ __('On order') }}</x-table.th><x-table.th align="right">{{ __('In production') }}</x-table.th><x-table.th align="right">{{ __('Shortfall') }}</x-table.th><x-table.th>{{ __('Blocking · next action') }}</x-table.th>
            </x-slot:head>
            @foreach ($rows as $r)
                @php($l = $r['line'])
                <tr wire:key="pl-{{ $l->id }}" wire:click="select({{ $l->id }})" @class(['cursor-pointer hover:bg-hover', 'bg-selected' => $lineId === $l->id])>
                    <x-table.td class="font-mono text-xs">{{ $l->order->number }}</x-table.td>
                    <x-table.td>{{ $l->order->customer->name }}</x-table.td>
                    <x-table.td wide>{{ $l->variant->fullLabel() }}</x-table.td>
                    <x-table.td @class(['text-danger' => ($l->due_date ?? $l->order->due_date)?->isPast()])>@date($l->due_date ?? $l->order->due_date)</x-table.td>
                    <x-table.td align="right">@qty($r['required'])</x-table.td>
                    <x-table.td align="right">@qty($r['free'])</x-table.td>
                    <x-table.td align="right">@qty($r['reserved'])</x-table.td>
                    <x-table.td align="right">@qty($r['on_order'])</x-table.td>
                    <x-table.td align="right">@qty($r['in_production'])</x-table.td>
                    <x-table.td align="right" @class(['font-semibold', 'text-danger' => (float) $r['shortfall'] > 0])>@qty($r['shortfall'])</x-table.td>
                    <x-table.td class="text-xs">{{ $r['blocker'] }} → <span class="font-medium">{{ $r['next'] }}</span></x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($rows->hasPages())<div class="border-t border-line px-4 py-3">{{ $rows->links() }}</div>@endif
    </x-card>

    @if ($line && $picture)
        <div class="grid gap-6 xl:grid-cols-2">
            <x-card :title="$line->order->number.' · '.$line->variant->fullLabel()" :description="'Required '.\App\Support\Format::qty($picture['required']).' · reserved '.\App\Support\Format::qty($picture['reserved']).' · free in stock '.\App\Support\Format::qty($picture['free'])">
                <div class="space-y-5">
                    <div>
                        <h3 class="text-sm font-semibold">{{ __('1. Reserve free stock') }}</h3>
                        @can('reservations.create')
                            <x-button size="sm" class="mt-2" wire:click="reserve" :disabled="(float) $picture['free'] <= 0 || \App\Support\Decimal::compare($picture['reserved'], $picture['required']) >= 0">{{ __('Reserve available free stock') }}</x-button>
                        @endcan
                    </div>
                    <form wire:submit="savePlan">
<x-form-errors :for="['buy', 'contractor', 'make', 'route_id']" />
                        <h3 class="text-sm font-semibold">{{ __('2. Split the rest') }} ({{ \App\Support\Format::qty(\App\Support\Decimal::sub($picture['required'], $picture['reserved'], 4)) }} {{ __('not covered by stock') }})</h3>
                        <div class="mt-2 grid gap-3 sm:grid-cols-4">
                            <x-input :label="__('Buy')" type="number" step="any" min="0" wire:model="buy" />
                            @module('production')
                            <x-input :label="__('Make in-house')" type="number" step="any" min="0" wire:model="make" />
                            <x-input :label="__('Contractor')" type="number" step="any" min="0" wire:model="contractor" />
                            <x-select :label="__('Route (make)')" wire:model="route_id" :options="$routes" placeholder="—" />
                            @endmodule
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @can('planning.create') <x-button type="submit" size="sm" variant="secondary">{{ __('Save plan') }}</x-button> @endcan
                            @if ((float) $line->plan_make > 0 && modules()->enabled('production'))
                                @can('ptcs.create') <x-button size="sm" :href="route('production.ptcs.create', ['line' => $line->id])">{{ __('Create PTC for') }} {{ \App\Support\Format::qty($line->plan_make) }}</x-button> @endcan
                            @endif
                            @if ((float) $line->plan_contractor > 0 && modules()->enabled('production'))
                                @can('contractor_jobs.create') <x-button size="sm" variant="ghost" :href="route('production.jobs.create')">{{ __('New contractor job') }}</x-button> @endcan
                            @endif
                        </div>
                    </form>
                </div>
            </x-card>

            <x-card :title="__('3. Materials for make + contractor')" :description="__('Required includes wastage. Free stock is used first, then incoming purchase orders; the rest is short.')">
                @if ($requirementsError)
                    <p class="text-sm text-danger">{{ $requirementsError }}</p>
                @elseif ($requirements === [])
                    <p class="text-sm text-subtle">{{ __('Nothing planned to make yet.') }}</p>
                @else
                    <table class="min-w-full text-sm">
                        <thead class="text-xs uppercase text-subtle"><tr><th class="py-1 text-start">{{ __('Component') }}</th><th class="py-1 text-end">{{ __('Required') }}</th><th class="py-1 text-end">{{ __('Free') }}</th><th class="py-1 text-end">{{ __('Incoming') }}</th><th class="py-1 text-end">{{ __('Short') }}</th></tr></thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($requirements as $r)
                                <tr>
                                    <td class="py-1" style="padding-left: {{ ($r['level'] - 1) * 1.25 }}rem">{{ $r['variant']->fullLabel() }} @if ($r['made'])<x-badge color="blue">{{ __('made') }}</x-badge>@endif</td>
                                    <td class="py-1 text-end tabular">@qty($r['required'])</td>
                                    <td class="py-1 text-end tabular">@qty($r['free'])</td>
                                    <td class="py-1 text-end tabular">@qty($r['incoming'])</td>
                                    <td @class(['py-1 text-end tabular font-semibold', 'text-danger' => (float) $r['shortage'] > 0])>@qty($r['shortage'])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-card>

            @if ($purchaseLabels->isNotEmpty())
                <x-card :title="__('4. Purchase orders')" :description="__('One draft purchase order per vendor, linked to this order line.')" class="xl:col-span-2" :padding="false">
                    <form wire:submit="createPurchaseOrders">
<x-form-errors :for="['purchase']" />
                        <x-table>
                            <x-slot:head><x-table.th>{{ __('Order') }}</x-table.th><x-table.th>{{ __('Item') }}</x-table.th><x-table.th align="right">{{ __('Quantity') }}</x-table.th><x-table.th>{{ __('Vendor') }}</x-table.th><x-table.th align="right">{{ __('Rate') }} ({{ base_currency() }})</x-table.th></x-slot:head>
                            @foreach ($purchaseLabels as $variantId => $label)
                                <tr wire:key="pp-{{ $variantId }}">
                                    <x-table.td><input type="checkbox" wire:model="purchase.{{ $variantId }}.order" aria-label="Order {{ $label }}" class="size-4 rounded border-line-strong bg-surface text-brand-600"></x-table.td>
                                    <x-table.td>{{ $label }}</x-table.td>
                                    <x-table.td align="right"><input type="number" step="any" min="0" wire:model="purchase.{{ $variantId }}.quantity" aria-label="{{ __('Quantity') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                                    <x-table.td>
                                        <select wire:model="purchase.{{ $variantId }}.vendor_id" aria-label="{{ __('Vendor') }}" class="w-64 rounded-md border-0 py-1.5 text-sm ring-1 ring-line-strong bg-surface"><option value="">{{ __('Choose…') }}</option>@foreach ($vendors as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                        @error("purchase.$variantId.vendor_id") <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                                    </x-table.td>
                                    <x-table.td align="right"><input type="number" step="any" min="0" wire:model="purchase.{{ $variantId }}.rate" aria-label="{{ __('Rate') }}" class="w-28 rounded-md border-0 py-1.5 text-end text-sm ring-1 ring-line-strong bg-surface"></x-table.td>
                                </tr>
                            @endforeach
                        </x-table>
                        @can('purchase_orders.create')
                            <div class="flex justify-end border-t border-line p-3"><x-button type="submit">{{ __('Create draft purchase orders') }}</x-button></div>
                        @endcan
                    </form>
                </x-card>
            @endif
        </div>
    @endif
</div>
