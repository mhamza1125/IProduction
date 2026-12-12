<x-card :title="__('Installments recovered')" :padding="false">
    <x-table :empty="__('Nothing recovered yet.')">
        <x-slot:head><x-table.th>{{ __('Month') }}</x-table.th><x-table.th align="right">{{ __('Amount') }}</x-table.th></x-slot:head>
        @foreach ($installments as $i)<tr wire:key="li-{{ $i->id }}"><x-table.td>{{ $i->month->format('M Y') }}</x-table.td><x-table.td align="right">@money($i->amount)</x-table.td></tr>@endforeach
    </x-table>
</x-card>
@if ($doc->isPosted())
    <x-card :title="__('Installment changes')" :description="__('Reduce, skip (0) or increase one month\'s installment. The last installment never exceeds the balance.')">
        <ul class="mb-4 space-y-1 text-sm">
            @forelse ($changes as $c)<li>{{ $c->month->format('M Y') }}: @money($c->amount) · {{ $c->reason }}</li>@empty<li class="text-subtle">{{ __('None.') }}</li>@endforelse
        </ul>
        @can('loans.override')
            <form wire:submit="changeInstallment" class="flex flex-wrap items-end gap-3">
<x-form-errors />
                <x-input :label="__('Month')" type="month" wire:model="change_month" />
                <x-input :label="__('Installment')" type="number" step="any" min="0" wire:model="change_amount" />
                <x-input :label="__('Reason')" wire:model="change_reason" class="min-w-64 flex-1" />
                <x-button type="submit" size="sm" variant="secondary">{{ __('Save change') }}</x-button>
            </form>
        @endcan
    </x-card>
@endif
