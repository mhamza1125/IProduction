<div>
    <x-page-header title="Settings" description="Company details appear on screens, invoices and other printed documents." />
    @include('core::settings-tabs')

    <form wire:submit="save" data-save-shortcut class="max-w-3xl space-y-6">
<x-form-errors />
        <x-card title="Company">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Company name" wire:model="name" required class="sm:col-span-2" />
                <x-textarea label="Address" wire:model="address" rows="3" class="sm:col-span-2" />
                <x-input label="Phone" wire:model="phone" />
                <x-input label="Email" type="email" wire:model="email" />
                @foreach ($taxFields as $field)
                    <x-input :label="$field->label" wire:model="tax_ids.{{ $field->key }}" :help="$field->help" wire:key="tax-{{ $field->key }}" />
                @endforeach
            </div>
        </x-card>

        <x-card title="Regional" description="How money, dates and numbers are shown, and which country's tax numbers and export fields are used. Storage does not change.">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select label="Country pack" wire:model.live="country_pack" :options="$packs" help="Tax numbers, export document fields and defaults for a country. Choosing one fills in its defaults below." />
                <x-select label="Base currency" wire:model="base_currency" :options="$currencies" :disabled="$baseLocked"
                          :help="$baseLocked ? 'Locked: transactions are already posted in it.' : 'Accounts, stock and costs are kept in it. Locked after the first posting.'" />
                <x-select label="Timezone" wire:model="timezone" :options="$timezones" />
                <x-select label="Date format" wire:model="date_format" :options="\App\Support\Regional\Regional::DATE_FORMATS" />
                <x-select label="Thousands separator" wire:model="thousands_separator" :options="\App\Support\Regional\Regional::THOUSANDS_SEPARATORS" />
                <x-select label="Decimal mark" wire:model="decimal_mark" :options="\App\Support\Regional\Regional::DECIMAL_MARKS" />
                <x-select label="Week starts on" wire:model="week_start" :options="$weekdays" />
            </div>
        </x-card>

        <x-card title="Printed documents">
            <div class="grid gap-4">
                <x-input label="Print header text" wire:model="print_header" help="One line under the company details, e.g. a slogan or licence number." />
                <x-input label="Print footer text" wire:model="print_footer" />
                <x-textarea label="Invoice terms" wire:model="invoice_terms" rows="4" />
            </div>
        </x-card>

        <x-card title="Export documents" description="Printed on commercial and proforma invoices.">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input label="Country" wire:model="country" help="Country of origin for items that don't name their own." />
                <x-input label="REX number" wire:model="rex_number" help="Registered Exporter number, for EU GSP preference." />
                <x-textarea label="Statement of origin" wire:model="origin_statement" rows="4" class="sm:col-span-2"
                            help="Printed on commercial invoices when filled in. {rex} is replaced by the REX number and {country} by the country. Use the exact wording your buyer's customs require." />
                <x-textarea label="Bank details" wire:model="bank_details" rows="3" class="sm:col-span-2" help="Bank, account title, IBAN and SWIFT for the buyer's payment." />
                <x-input label="Proforma valid for (days)" type="number" min="1" max="365" wire:model="proforma_validity_days" />
            </div>
        </x-card>

        <x-card title="Logo">
            <div class="flex items-center gap-6">
                <div class="flex h-20 w-40 items-center justify-center rounded-md bg-hover">
                    @if ($logo)
                        <img src="{{ $logo->temporaryUrl() }}" alt="New logo" class="max-h-16 max-w-36">
                    @elseif ($logoPath)
                        <img src="{{ Storage::disk('public')->url($logoPath) }}" alt="Current logo" class="max-h-16 max-w-36">
                    @else
                        <span class="text-xs text-subtle">No logo</span>
                    @endif
                </div>
                <div>
                    <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="text-sm text-muted file:mr-3 file:rounded-md file:border-0 file:bg-hover file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-muted hover:file:bg-line">
                    <p class="mt-1 text-xs text-subtle">PNG, JPG or WebP, up to 2 MB. Resized to 600px wide.</p>
                    <div wire:loading wire:target="logo" class="text-xs text-subtle">Uploading…</div>
                    @error('logo') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-card>

        <x-card title="Accounting and tolerances">
            <div class="grid gap-4 sm:grid-cols-2">
            <x-select label="Fiscal year starts in" wire:model="fiscal_year_start_month" class="sm:w-64" :options="$months"
                      help="Used for fiscal-year reports. The country pack suggests its usual start." />
            <x-input label="Over-receipt tolerance (%)" type="number" step="0.01" min="0" max="100" wire:model="over_receipt_percent"
                     help="Extra quantity a vendor or contractor may deliver without an authorised decision. Default 0." />
            <x-checkbox wire:model="auto_depreciation" label="Post last month's depreciation automatically on the 1st" help="Otherwise run it from Finance › Assets." class="sm:col-span-2" />
            </div>
        </x-card>

        @can('settings.edit')
            <div class="flex justify-end">
                <x-button type="submit" wire:loading.attr="disabled">Save settings</x-button>
            </div>
        @endcan
    </form>
</div>
