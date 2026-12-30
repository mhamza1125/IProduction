{{-- One "Vouchers" area: the register and the documents behind each kind of voucher. --}}
@php
    $u = auth()->user();
    $tabs = array_filter([
        $u?->can('journals.view') ? ['finance.journals.*', route('finance.journals.index'), __('All vouchers')] : null,
        $u?->can('payments.view') ? ['finance.payments.*', route('finance.payments.index'), __('Payments')] : null,
        $u?->can('receipts.view') ? ['finance.receipts.*', route('finance.receipts.index'), __('Customer receipts')] : null,
        $u?->can('transfers.view') ? ['finance.transfers.*', route('finance.transfers.index'), __('Contra')] : null,
        $u?->can('currency_conversions.view') ? ['finance.conversions.*', route('finance.conversions.index'), __('Conversions')] : null,
        $u?->can('journal_vouchers.view') ? ['finance.vouchers.*', route('finance.vouchers.index'), __('Journal and other vouchers')] : null,
        $u?->can('expenses.view') ? ['finance.expenses.*', route('finance.expenses.index'), __('Expense bills')] : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-1 border-b border-line" aria-label="{{ __('Vouchers') }}">
    @foreach ($tabs as [$pattern, $url, $label])
        <a href="{{ $url }}" wire:navigate @class([
            '-mb-px border-b-2 px-3 py-2 text-sm font-medium',
            'border-primary text-fg' => request()->routeIs($pattern),
            'border-transparent text-muted hover:text-fg' => ! request()->routeIs($pattern),
        ])>{{ $label }}</a>
    @endforeach
</nav>
