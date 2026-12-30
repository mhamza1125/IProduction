{{-- "New voucher" menu: each kind of voucher opens its own form. --}}
@php
    $u = auth()->user();
    $choices = array_filter([
        $u?->can('payments.create') ? [route('finance.payments.create'), __('Payment (CPV / BPV)'), __('Pay a vendor, contractor, employee or an expense')] : null,
        $u?->can('receipts.create') ? [route('finance.receipts.create'), __('Customer receipt (CRV / BRV)'), __('Money from a customer, set against invoices')] : null,
        $u?->can('journal_vouchers.create') ? [route('finance.vouchers.create', ['mode' => 'receipt']), __('Other receipt (CRV / BRV)'), __('Money from any other source, over several lines')] : null,
        $u?->can('journal_vouchers.create') ? [route('finance.vouchers.create', ['mode' => 'payment']), __('Other payment (CPV / BPV)'), __('Money paid out over several lines')] : null,
        $u?->can('transfers.create') ? [route('finance.transfers.create'), __('Contra (CV)'), __('Move money between your own cash and bank accounts')] : null,
        $u?->can('currency_conversions.create') ? [route('finance.conversions.create'), __('Currency conversion (CV)'), __('Convert foreign currency into :base', ['base' => base_currency()])] : null,
        $u?->can('journal_vouchers.create') ? [route('finance.vouchers.create'), __('Journal voucher (JV)'), __('Adjustments that move no cash or bank money')] : null,
    ]);
@endphp
@if ($choices !== [])
    <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false">
        <x-button icon="plus" x-on:click="open = ! open" aria-haspopup="true">{{ __('New voucher') }}</x-button>
        <div x-show="open" x-cloak class="absolute end-0 z-20 mt-1 w-80 rounded-md bg-raised py-1 text-sm shadow-lg ring-1 ring-line">
            @foreach ($choices as [$url, $label, $hint])
                <a href="{{ $url }}" wire:navigate class="block px-3 py-2 hover:bg-hover">
                    <span class="font-medium text-fg">{{ $label }}</span><br><span class="text-xs text-subtle">{{ $hint }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif
