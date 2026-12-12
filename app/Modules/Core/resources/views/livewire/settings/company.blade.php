<div>
    <x-page-header :title="__('Settings')" :description="__('Company details appear on screens, invoices and other printed documents.')" />
    @include('core::settings-tabs')

    <form wire:submit="save" data-save-shortcut class="max-w-3xl space-y-6">
<x-form-errors />
        <x-card :title="__('Company')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Company name')" wire:model="name" required class="sm:col-span-2" />
                <x-textarea :label="__('Address')" wire:model="address" rows="3" class="sm:col-span-2" />
                <x-input :label="__('Phone')" wire:model="phone" />
                <x-input :label="__('Email')" type="email" wire:model="email" />
                @foreach ($taxFields as $field)
                    <x-input :label="$field->label" wire:model="tax_ids.{{ $field->key }}" :help="$field->help" wire:key="tax-{{ $field->key }}" />
                @endforeach
            </div>
        </x-card>

        <x-card :title="__('Regional')" :description="__('How money, dates and numbers are shown, and which country\'s tax numbers and export fields are used. Storage does not change.')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select :label="__('Country pack')" wire:model.live="country_pack" :options="$packs" :help="__('Tax numbers, export document fields and defaults for a country. Choosing one fills in its defaults below.')" />
                <x-select :label="__('Base currency')" wire:model="base_currency" :options="$currencies" :disabled="$baseLocked"
                          :help="$baseLocked ? 'Locked: transactions are already posted in it.' : 'Accounts, stock and costs are kept in it. Locked after the first posting.'" />
                <x-select :label="__('Timezone')" wire:model="timezone" :options="$timezones" />
                <x-select :label="__('Date format')" wire:model="date_format" :options="\App\Support\Regional\Regional::DATE_FORMATS" />
                <x-select :label="__('Thousands separator')" wire:model="thousands_separator" :options="\App\Support\Regional\Regional::THOUSANDS_SEPARATORS" />
                <x-select :label="__('Decimal mark')" wire:model="decimal_mark" :options="\App\Support\Regional\Regional::DECIMAL_MARKS" />
                <x-select :label="__('Week starts on')" wire:model="week_start" :options="$weekdays" />
                <x-select :label="__('Default language')" wire:model="locale" :options="\App\Support\Localization::available()" :help="__('Users can choose their own in Profile.')" />
            </div>
        </x-card>

        <x-card :title="__('Printed documents')">
            <div class="grid gap-4">
                <x-input :label="__('Print header text')" wire:model="print_header" :help="__('One line under the company details, e.g. a slogan or licence number.')" />
                <x-input :label="__('Print footer text')" wire:model="print_footer" />
                <x-textarea :label="__('Invoice terms')" wire:model="invoice_terms" rows="4" />
            </div>
        </x-card>

        <x-card :title="__('Export documents')" :description="__('Printed on commercial and proforma invoices.')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Country')" wire:model="country" :help="__('Country of origin for items that don\'t name their own.')" />
                <x-input :label="__('REX number')" wire:model="rex_number" :help="__('Registered Exporter number, for EU GSP preference.')" />
                <x-textarea :label="__('Statement of origin')" wire:model="origin_statement" rows="4" class="sm:col-span-2"
                            :help="__('Printed on commercial invoices when filled in. {rex} is replaced by the REX number and {country} by the country. Use the exact wording your buyer\'s customs require.')" />
                <x-textarea :label="__('Bank details')" wire:model="bank_details" rows="3" class="sm:col-span-2" :help="__('Bank, account title, IBAN and SWIFT for the buyer\'s payment.')" />
                <x-input :label="__('Proforma valid for (days)')" type="number" min="1" max="365" wire:model="proforma_validity_days" />
            </div>
        </x-card>

        <x-card :title="__('Logo')">
            <div class="flex items-center gap-6">
                <div class="flex h-20 w-40 items-center justify-center rounded-md bg-hover">
                    @if ($logo)
                        <img src="{{ $logo->temporaryUrl() }}" alt="{{ __('New logo') }}" class="max-h-16 max-w-36">
                    @elseif ($logoPath)
                        <img src="{{ Storage::disk('public')->url($logoPath) }}" alt="{{ __('Current logo') }}" class="max-h-16 max-w-36">
                    @else
                        <span class="text-xs text-subtle">{{ __('No logo') }}</span>
                    @endif
                </div>
                <div>
                    <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="text-sm text-muted file:me-3 file:rounded-md file:border-0 file:bg-hover file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-muted hover:file:bg-line">
                    <p class="mt-1 text-xs text-subtle">{{ __('PNG, JPG or WebP, up to 2 MB. Resized to 600px wide.') }}</p>
                    <div wire:loading wire:target="logo" class="text-xs text-subtle">{{ __('Uploading…') }}</div>
                    @error('logo') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-card>

        <x-card :title="__('Accounting and tolerances')">
            <div class="grid gap-4 sm:grid-cols-2">
            <x-select :label="__('Fiscal year starts in')" wire:model="fiscal_year_start_month" class="sm:w-64" :options="$months"
                      :help="__('Used for fiscal-year reports. The country pack suggests its usual start.')" />
            <x-input :label="__('Over-receipt tolerance (%)')" type="number" step="0.01" min="0" max="100" wire:model="over_receipt_percent"
                     :help="__('Extra quantity a vendor or contractor may deliver without an authorised decision. Default 0.')" />
            <x-checkbox wire:model="auto_depreciation" :label="__('Post last month\'s depreciation automatically on the 1st')" :help="__('Otherwise run it from Finance › Assets.')" class="sm:col-span-2" />
            </div>
        </x-card>

        @can('settings.edit')
            <div class="flex justify-end">
                <x-button type="submit" wire:loading.attr="disabled">{{ __('Save settings') }}</x-button>
            </div>
        @endcan
    </form>
</div>
