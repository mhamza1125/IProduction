<div>
    <x-page-header :title="__('Bank reconciliation')" :description="__('Import the bank statement, match it with the entries in the books, then finalize the reconciliation for a date. Finalized entries cannot be reversed until unreconciled.')">
        <x-select wire:model.live="accountId" :options="$accounts" aria-label="{{ __('Account') }}" />
    </x-page-header>

    @if ($account)
        <div class="grid gap-6 xl:grid-cols-3">
            <x-card :title="__('Statement columns')">
                <form wire:submit="saveMapping" class="space-y-3">
<x-form-errors :for="['columns', 'date_format']" />
                    <p class="text-xs text-subtle">{{ __('The heading of each column in this bank\'s file. Use either the signed amount or withdrawal and deposit.') }}</p>
                    @foreach ($fields as $key => $label)
                        <x-input :label="__($label)" wire:model="columns.{{ $key }}" />
                    @endforeach
                    <x-select :label="__('Date format')" wire:model="date_format" :options="['d/m/Y' => '31/12/2026', 'd-m-Y' => '31-12-2026', 'd.m.Y' => '31.12.2026', 'm/d/Y' => '12/31/2026', 'Y-m-d' => '2026-12-31', 'd/m/y' => '31/12/26', 'd-M-Y' => '31-Dec-2026', 'd M Y' => '31 Dec 2026']" />
                    @can('bank_reconciliations.edit')<x-button type="submit" variant="secondary" size="sm">{{ __('Save columns') }}</x-button>@endcan
                </form>
                @can('bank_reconciliations.create')
                    <form wire:submit="importFile" class="mt-6 space-y-3 border-t border-line pt-4">
<x-form-errors :for="['file']" />
                        <input type="file" wire:model="file" accept=".csv,.xlsx,.xls" aria-label="{{ __('Statement file') }}" class="text-sm">
                        @error('file')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                        <x-button type="submit" size="sm">{{ __('Import statement') }}</x-button>
                    </form>
                @endcan
            </x-card>

            <x-card :title="__('Reconciliation')" class="xl:col-span-2">
                <form wire:submit="finalize" class="flex flex-wrap items-end gap-3">
<x-form-errors :for="['as_of', 'statement_balance']" />
                    <x-date-input :label="__('As of')" wire:model.live="as_of" />
                    <x-input :label="__('Statement balance')" type="number" step="0.01" wire:model.live.debounce.500ms="statement_balance" :placeholder="__('From the statement')" />
                    @can('bank_reconciliations.post')<x-button type="submit">{{ __('Finalize') }}</x-button>@endcan
                </form>
                @if ($figures)
                    <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-3" data-figures>
                        <dt class="text-subtle">{{ __('Statement balance') }}</dt><dd class="text-end sm:col-span-2">@money($figures['statement_balance'])</dd>
                        <dt class="text-subtle">{{ __('+ Deposits not on the statement') }}</dt><dd class="text-end sm:col-span-2">@money($figures['uncleared_deposits'])</dd>
                        <dt class="text-subtle">{{ __('− Payments not on the statement') }}</dt><dd class="text-end sm:col-span-2">@money($figures['uncleared_payments'])</dd>
                        <dt class="font-medium">{{ __('Adjusted bank balance') }}</dt><dd class="text-end font-medium sm:col-span-2">@money($figures['adjusted'])</dd>
                        <dt class="text-subtle">{{ __('Book balance') }}</dt><dd class="text-end sm:col-span-2">@money($figures['book_balance'])</dd>
                        <dt class="text-subtle">{{ __('Statement lines not in the books') }}</dt><dd class="text-end sm:col-span-2">@money($figures['unrecorded'])</dd>
                        <dt class="font-medium">{{ __('Difference') }}</dt><dd @class(['text-end font-semibold sm:col-span-2', 'text-success' => (float) $figures['difference'] === 0.0, 'text-danger' => (float) $figures['difference'] !== 0.0])>@money($figures['difference'])</dd>
                    </dl>
                @endif
                @if ($reconciliations->isNotEmpty())
                    <div class="mt-4 border-t border-line pt-3 text-sm">
                        @foreach ($reconciliations as $r)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-1" wire:key="rec-{{ $r->id }}">
                                <span>@date($r->reconciliation_date) · @money($r->statement_balance) · <x-status :status="$r->status" /></span>
                                @if ($r->isFinalized() && $loop->first)
                                    @can('bank_reconciliations.override')
                                        <span class="flex items-center gap-2"><input wire:model="reason" placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}" class="rounded-md border-0 bg-surface py-1 text-sm ring-1 ring-line-strong"><x-button size="sm" variant="ghost" wire:click="unreconcile({{ $r->id }})">{{ __('Unreconcile') }}</x-button></span>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                        @error('reason')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                    </div>
                @endif
            </x-card>
        </div>

        <div class="mt-6 flex flex-wrap gap-2">
            @can('bank_reconciliations.edit')
                <x-button variant="secondary" wire:click="autoMatch">{{ __('Match automatically') }}</x-button>
                <x-button wire:click="matchSelected">{{ __('Match selected') }}</x-button>
            @endcan
            @error('pickStatement')<p class="text-sm text-danger">{{ $message }}</p>@enderror
        </div>

        <div class="mt-4 grid gap-6 xl:grid-cols-2">
            <x-card :title="__('Statement lines not matched')" :padding="false">
                <x-table :empty="__('Nothing to match.')">
                    <x-slot:head><x-table.th></x-table.th><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('Description') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                    @foreach ($statementLines as $s)
                        <tr wire:key="sl-{{ $s->id }}">
                            <x-table.td><input type="checkbox" wire:model="pickStatement" value="{{ $s->id }}" aria-label="{{ __('Select') }}" class="size-4 rounded border-line-strong"></x-table.td>
                            <x-table.td class="whitespace-nowrap">@date($s->line_date)</x-table.td>
                            <x-table.td>{{ $s->description }} <span class="text-xs text-subtle">{{ $s->reference }}</span></x-table.td>
                            <x-table.td align="right">@money($s->amount)</x-table.td>
                            <x-table.td align="right">@can('bank_reconciliations.edit')<x-button size="sm" variant="ghost" wire:click="startEntry({{ $s->id }})">{{ __('Create entry') }}</x-button>@endcan</x-table.td>
                        </tr>
                        @if ($entryLineId === $s->id)
                            <tr wire:key="sle-{{ $s->id }}"><td colspan="5" class="bg-sunken px-4 py-3">
                                <form wire:submit="createEntry" class="flex flex-wrap items-end gap-3">
<x-form-errors :for="['entry_account_id', 'entry_memo']" />
                                    <x-select :label="__('Account')" wire:model="entry_account_id" :options="$heads" :placeholder="__('Choose…')" />
                                    <x-input :label="__('Memo')" wire:model="entry_memo" />
                                    <x-button type="submit" size="sm">{{ __('Book and match') }}</x-button>
                                </form>
                            </td></tr>
                        @endif
                    @endforeach
                </x-table>
            </x-card>
            <x-card :title="__('Book entries not matched')" :padding="false">
                <x-table :empty="__('Nothing to match.')">
                    <x-slot:head><x-table.th></x-table.th><x-table.th>{{ __('Date') }}</x-table.th><x-table.th>{{ __('Entry') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th></x-slot:head>
                    @foreach ($bookLines as $j)
                        <tr wire:key="bl-{{ $j->id }}">
                            <x-table.td><input type="checkbox" wire:model="pickBook" value="{{ $j->id }}" aria-label="{{ __('Select') }}" class="size-4 rounded border-line-strong"></x-table.td>
                            <x-table.td class="whitespace-nowrap">@date($j->line_date)</x-table.td>
                            <x-table.td><span class="font-mono text-xs">{{ $j->journal->number }}</span> {{ $j->memo ?? $j->journal->description }}</x-table.td>
                            <x-table.td align="right">@money(\App\Support\Decimal::sub($j->debit, $j->credit))</x-table.td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>

        <x-card :title="__('Matched')" :padding="false" class="mt-6">
            <x-table :empty="__('No matches yet.')">
                <x-slot:head><x-table.th>{{ __('Statement') }}</x-table.th><x-table.th>{{ __('Books') }}</x-table.th><x-table.th></x-table.th></x-slot:head>
                @foreach ($matches as $group => $rows)
                    <tr wire:key="m-{{ $group }}">
                        <x-table.td>@foreach ($rows->whereNotNull('s_date') as $r)<div>@date($r->s_date) · {{ $r->description }} · @money($r->amount)</div>@endforeach</x-table.td>
                        <x-table.td>@foreach ($rows->whereNotNull('j_date') as $r)<div>@date($r->j_date) · @money(\App\Support\Decimal::sub($r->debit, $r->credit))</div>@endforeach</x-table.td>
                        <x-table.td align="right">@can('bank_reconciliations.edit')<x-button size="sm" variant="ghost" wire:click="unmatch('{{ $group }}')">{{ __('Unmatch') }}</x-button>@endcan</x-table.td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    @else
        <x-card><p class="text-sm text-muted">{{ __('Add a bank account first (Finance › Accounts).') }}</p></x-card>
    @endif
</div>
