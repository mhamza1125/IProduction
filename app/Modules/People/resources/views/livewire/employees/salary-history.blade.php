<x-card :title="__('Pay history')" :description="__('Every salary or daily rate with the date it took effect. A back-dated change is paid as arrears in the next payroll.')">
    @if ($basis === null)
        <p class="text-sm text-muted">{{ __('Piece-rate (wage) employees are paid from their work rates, not a salary.') }}</p>
    @endif
    <x-table :empty="__('No pay rates recorded yet.')">
        <x-slot:head>
            <x-table.th>{{ __('From') }}</x-table.th>
            <x-table.th>{{ __('Basis') }}</x-table.th>
            <x-table.th align="right">{{ __('Amount') }}</x-table.th>
            <x-table.th align="right">{{ __('Change') }}</x-table.th>
            <x-table.th>{{ __('Reason') }}</x-table.th>
            <x-table.th>{{ __('Recorded') }}</x-table.th>
            <x-table.th></x-table.th>
        </x-slot:head>
        @foreach ($rows as $r)
            <tr wire:key="rev-{{ $r->id }}">
                <x-table.td>@date($r->effective_from)@if ($current?->id === $r->id) <x-badge color="green">{{ __('current') }}</x-badge>@elseif ($r->effective_from->isFuture()) <x-badge color="blue">{{ __('upcoming') }}</x-badge>@endif</x-table.td>
                <x-table.td>{{ __(\App\Modules\People\Models\SalaryRevision::BASES[$r->basis] ?? $r->basis) }}</x-table.td>
                <x-table.td align="right">@money($r->amount)</x-table.td>
                <x-table.td align="right">@if (($changes[$r->id] ?? null) !== null){{ (\App\Support\Decimal::isNegative($changes[$r->id]) ? '' : '+').$changes[$r->id] }}%@endif</x-table.td>
                <x-table.td>{{ $r->reason }}</x-table.td>
                <x-table.td class="text-xs text-subtle">@date($r->created_at) · {{ $r->creator?->name }}</x-table.td>
                <x-table.td align="right">
                    @can('salary.edit')
                        <x-button variant="ghost" size="sm" icon="trash" wire:click="remove({{ $r->id }})" wire:confirm="{{ __('Delete this pay rate? Only rates no posted payroll used can be deleted.') }}">{{ __('Delete') }}</x-button>
                    @endcan
                </x-table.td>
            </tr>
        @endforeach
    </x-table>

    @if ($basis !== null)
        @can('salary.edit')
            <form wire:submit="record" class="mt-4 border-t border-line pt-4">
<x-form-errors />
                <p class="mb-3 text-sm font-medium">{{ __('Record a change') }}</p>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-input :label="($basis === 'daily' ? __('New daily rate') : __('New monthly salary')).' ('.base_currency().')'" type="number" step="0.01" min="0" wire:model="amount" required />
                    <x-date-input :label="__('Effective from')" wire:model="effective_from" required />
                    <x-input :label="__('Reason')" wire:model="reason" :placeholder="__('e.g. Annual increment')" />
                </div>
                <div class="mt-3 flex justify-end"><x-button type="submit">{{ __('Record') }}</x-button></div>
            </form>
        @endcan
    @endif
</x-card>
