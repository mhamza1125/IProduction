<div>
    <x-page-header :title="__('Cheques')" :description="__('Cheques received from customers and issued to payees, including post-dated ones. Received cheques kept in hand reach the bank when they clear.')" />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-card>
            <p class="text-xs text-subtle">{{ __('To deposit this week (received)') }}</p>
            <p class="mt-1 text-lg font-semibold">{{ $dueThisWeek->get('received', collect())->count() }}</p>
            <p class="text-xs text-muted">@foreach ($dueThisWeek->get('received', collect())->groupBy('currency_code') as $cur => $list) @money(\App\Support\Decimal::sum($list->pluck('amount')), $cur) @endforeach</p>
        </x-card>
        <x-card>
            <p class="text-xs text-subtle">{{ __('Due to be presented this week (issued)') }}</p>
            <p class="mt-1 text-lg font-semibold">{{ $dueThisWeek->get('issued', collect())->count() }}</p>
            <p class="text-xs text-muted">@if ($dueThisWeek->get('issued', collect())->isNotEmpty()) @money(\App\Support\Decimal::sum($dueThisWeek->get('issued')->pluck('amount')), base_currency()) @endif</p>
        </x-card>
        <x-card>
            <p class="text-xs text-subtle">{{ __('Past their date and not cleared') }}</p>
            <p @class(['mt-1 text-lg font-semibold', 'text-warning' => $overdue > 0])>{{ $overdue }}</p>
        </x-card>
    </div>

    @if ($action && $current)
        <form wire:submit="confirm" class="mb-6">
<x-form-errors />
            <x-card :title="__('Cheque :no', ['no' => $current->cheque_no]).' · '.($current->party?->name ?? '')" :description="\App\Support\Format::money($current->amount, $current->currency_code).' · '.__('dated').' '.\App\Support\Format::date($current->cheque_date)">
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-date-input :label="__('Date')" wire:model="action_date" required />
                    @if ($action === 'deposit' || ($action === 'clear' && $current->direction === 'received' && ! $current->money_account_id) || $action === 'bounce')
                        <x-select :label="$action === 'bounce' ? __('Bank (for charges)') : __('Bank account')" wire:model="bank_id" :options="$banks" placeholder="—" />
                    @endif
                    @if (in_array($action, ['bounce', 'return', 'cancel'], true))
                        <x-input :label="__('Reason')" wire:model="reason" required />
                    @endif
                    @if ($action === 'bounce' && $current->direction === 'received')
                        <x-input :label="__('Bank charges')" type="number" step="0.01" min="0" wire:model="charges" />
                    @endif
                </div>
                @if (in_array($action, ['bounce', 'return', 'cancel'], true))
                    <p class="mt-3 text-sm text-warning">{{ $current->direction === 'received' ? __('The receipt is reversed and the invoices it paid are open again.') : __('The payment is reversed and the bills it paid are open again.') }}</p>
                @endif
                <x-slot:footer>
                    <x-button type="button" variant="ghost" wire:click="cancelAction">{{ __('Back') }}</x-button>
                    <x-button type="submit">{{ __(ucfirst($action)) }}</x-button>
                </x-slot:footer>
            </x-card>
        </form>
    @endif

    <x-card :padding="false">
        <x-table.toolbar :placeholder="__('Search cheque no. or bank…')" dates :export="auth()->user()->can('cheques.export')">
            <select wire:model.live="direction" aria-label="{{ __('Direction') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('Received and issued') }}</option><option value="received">{{ __('Received') }}</option><option value="issued">{{ __('Issued') }}</option>
            </select>
            <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-md border-0 bg-surface py-2 ps-3 pe-8 text-sm ring-1 ring-inset ring-line-strong">
                <option value="">{{ __('All statuses') }}</option>@foreach ($statuses as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach
            </select>
        </x-table.toolbar>
        <x-table :empty="__('No cheques.')">
            <x-slot:head>
                <x-table.th sortable="cheque_date" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Cheque date') }}</x-table.th>
                <x-table.th sortable="cheque_no" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Cheque no.') }}</x-table.th>
                <x-table.th>{{ __('Party') }}</x-table.th><x-table.th>{{ __('Document') }}</x-table.th>
                <x-table.th sortable="amount" :sort-field="$sortField" :sort-direction="$sortDirection" align="right">{{ __('Amount') }}</x-table.th>
                <x-table.th sortable="status" :sort-field="$sortField" :sort-direction="$sortDirection">{{ __('Status') }}</x-table.th><x-table.th></x-table.th>
            </x-slot:head>
            @foreach ($cheques as $c)
                <tr wire:key="chq-{{ $c->id }}">
                    <x-table.td>@date($c->cheque_date)@if ($c->isPostDated()) <x-badge color="blue">{{ __('post-dated') }}</x-badge>@endif</x-table.td>
                    <x-table.td class="font-mono text-xs">{{ $c->cheque_no }}<div class="text-subtle">{{ $c->direction === 'received' ? __('Received') : __('Issued') }}@if ($c->bank_name) · {{ $c->bank_name }}@endif</div></x-table.td>
                    <x-table.td>{{ $c->party?->name }}</x-table.td>
                    <x-table.td class="font-mono text-xs">
                        @if ($c->receipt)<a href="{{ route('finance.receipts.show', $c->receipt) }}" wire:navigate class="text-link hover:underline">{{ $c->receipt->number }}</a>@endif
                        @if ($c->payment)<a href="{{ route('finance.payments.show', $c->payment) }}" wire:navigate class="text-link hover:underline">{{ $c->payment->number }}</a>@endif
                    </x-table.td>
                    <x-table.td align="right">@money($c->amount, $c->currency_code)</x-table.td>
                    <x-table.td>{{ __(\App\Modules\Finance\Models\Cheque::STATUSES[$c->status] ?? $c->status) }}@if ($c->reason)<div class="text-xs text-subtle">{{ $c->reason }}</div>@endif</x-table.td>
                    <x-table.td align="right" class="whitespace-nowrap">
                        @can('cheques.edit')
                            @if ($c->status === 'in_hand')
                                <x-button size="sm" variant="ghost" wire:click="start('deposit', {{ $c->id }})">{{ __('Deposit') }}</x-button>
                                <x-button size="sm" variant="ghost" wire:click="start('return', {{ $c->id }})">{{ __('Return') }}</x-button>
                            @endif
                            @if (in_array($c->status, ['in_hand', 'deposited', 'issued'], true))
                                <x-button size="sm" variant="ghost" wire:click="start('clear', {{ $c->id }})">{{ __('Cleared') }}</x-button>
                                <x-button size="sm" variant="ghost" wire:click="start('bounce', {{ $c->id }})">{{ __('Bounced') }}</x-button>
                            @endif
                            @if ($c->status === 'issued')
                                <x-button size="sm" variant="ghost" wire:click="start('cancel', {{ $c->id }})">{{ __('Cancel') }}</x-button>
                            @endif
                        @endcan
                    </x-table.td>
                </tr>
            @endforeach
        </x-table>
        @if ($cheques->hasPages()) <div class="border-t border-line px-4 py-3">{{ $cheques->links() }}</div> @endif
    </x-card>
</div>
