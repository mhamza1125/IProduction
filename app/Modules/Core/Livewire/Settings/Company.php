<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\Settings;
use App\Support\Localization;
use App\Support\Regional\Regional;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Company settings')]
class Company extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    /** @var array<string, string> the country pack's company identifiers (NTN, VAT number…) */
    public array $tax_ids = [];

    public string $invoice_terms = '';

    public string $print_header = '';

    public string $print_footer = '';

    public string $country = '';

    public string $rex_number = '';

    public string $origin_statement = '';

    public string $bank_details = '';

    public int $proforma_validity_days = 30;

    public string $over_receipt_percent = '0';

    public int $fiscal_year_start_month = 7;

    public bool $auto_depreciation = false;

    // Regional (Settings › Company). A value left as the country pack's default is saved as chosen.
    public string $country_pack = '';

    public string $base_currency = '';

    public string $timezone = '';

    public string $date_format = '';

    public string $thousands_separator = ',';

    public string $decimal_mark = '.';

    public int $week_start = 1;

    /** Company default interface language (users can choose their own). */
    public string $locale = 'en';

    public ?TemporaryUploadedFile $logo = null;

    #[Locked]
    public ?string $logoPath = null;

    public function mount(Settings $settings): void
    {
        $this->name = (string) $settings->get('company.name');
        $this->address = (string) $settings->get('company.address');
        $this->phone = (string) $settings->get('company.phone');
        $this->email = (string) $settings->get('company.email');
        $this->tax_ids = array_map('strval', (array) ($settings->get('company.tax_ids') ?? []));
        $this->invoice_terms = (string) $settings->get('company.invoice_terms');
        $this->print_header = (string) $settings->get('company.print_header');
        $this->print_footer = (string) $settings->get('company.print_footer');
        $regional = app(Regional::class);
        $this->country = $regional->country();
        $this->country_pack = $regional->pack()->key();
        $this->base_currency = $regional->baseCurrency();
        $this->timezone = $regional->timezone();
        $this->date_format = $regional->dateFormat();
        $this->thousands_separator = $regional->thousandsSeparator();
        $this->decimal_mark = $regional->decimalMark();
        $this->week_start = $regional->weekStart();
        $this->locale = (string) ($settings->get('regional.locale') ?? config('app.locale'));
        $this->rex_number = (string) $settings->get('company.rex_number');
        $this->origin_statement = (string) $settings->get('company.origin_statement');
        $this->bank_details = (string) $settings->get('company.bank_details');
        $this->proforma_validity_days = (int) $settings->get('sales.proforma_validity_days');
        $this->over_receipt_percent = (string) $settings->get('tolerance.over_receipt_percent');
        $this->fiscal_year_start_month = $regional->fiscalYearStartMonth();
        $this->auto_depreciation = (bool) $settings->get('finance.auto_depreciation');
        $this->logoPath = $settings->get('company.logo_path');
    }

    /** Choosing another country pack fills in its defaults; the user can still change them before saving. */
    public function updatedCountryPack(string $key): void
    {
        $pack = Regional::packs()[$key] ?? null;
        if ($pack === null) {
            return;
        }
        $defaults = $pack->defaults();
        if (! app(Regional::class)->baseCurrencyLocked()) {
            $this->base_currency = $defaults['currency'];
        }
        $this->timezone = $defaults['timezone'];
        $this->date_format = $defaults['date_format'];
        $this->thousands_separator = $defaults['thousands_separator'];
        $this->decimal_mark = $defaults['decimal_mark'];
        $this->week_start = $defaults['week_start'];
        $this->fiscal_year_start_month = $defaults['fiscal_year_start_month'];
        if ($this->country === '') {
            $this->country = $defaults['country'];
        }
    }

    public function save(Settings $settings): void
    {
        $this->authorize('settings.edit');
        $regional = app(Regional::class);
        $pack = Regional::packs()[$this->country_pack] ?? $regional->pack();
        [$taxRules, $taxMessages, $taxAttributes] = Regional::fieldValidation($pack->taxIdFields('company'), 'tax_ids');

        $data = $this->validate($taxRules + [
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'invoice_terms' => ['nullable', 'string', 'max:2000'],
            'print_header' => ['nullable', 'string', 'max:300'],
            'print_footer' => ['nullable', 'string', 'max:300'],
            'country' => ['nullable', 'string', 'max:60'],
            'rex_number' => ['nullable', 'string', 'max:40'],
            'origin_statement' => ['nullable', 'string', 'max:2000'],
            'bank_details' => ['nullable', 'string', 'max:1000'],
            'proforma_validity_days' => ['required', 'integer', 'between:1,365'],
            'over_receipt_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'auto_depreciation' => ['boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'country_pack' => ['required', Rule::in(array_keys(Regional::packs()))],
            // A new base currency must be a known currency; keeping the current one needs no lookup.
            'base_currency' => ['required', ...($this->base_currency !== $regional->baseCurrency() ? [Rule::exists('currencies', 'code')] : [])],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'date_format' => ['required', Rule::in(array_keys(Regional::DATE_FORMATS))],
            'thousands_separator' => ['present', Rule::in(array_keys(Regional::THOUSANDS_SEPARATORS))],
            'decimal_mark' => ['required', Rule::in(array_keys(Regional::DECIMAL_MARKS))],
            'week_start' => ['required', 'integer', 'between:0,6'],
            'locale' => ['required', Rule::in(array_keys(Localization::available()))],
        ], $taxMessages, $taxAttributes);

        if ($data['thousands_separator'] === $data['decimal_mark']) {
            $this->addError('thousands_separator', __('The thousands separator and the decimal mark must differ.'));

            return;
        }
        $currentBase = $regional->baseCurrency();
        if ($data['base_currency'] !== $currentBase && $regional->baseCurrencyLocked()) {
            $this->addError('base_currency', "Transactions are already posted in {$currentBase}; the base currency can no longer change.");

            return;
        }

        if ($this->logo !== null) {
            $this->logoPath = $this->storeLogo($this->logo);
            $this->logo = null;
        }

        $settings->setMany([
            'company.name' => $data['name'],
            'company.address' => $data['address'] ?: null,
            'company.phone' => $data['phone'] ?: null,
            'company.email' => $data['email'] ?: null,
            'company.tax_ids' => Regional::cleanFields($pack->taxIdFields('company'), $this->tax_ids),
            'company.invoice_terms' => $data['invoice_terms'] ?: null,
            'company.print_header' => $data['print_header'] ?: null,
            'company.print_footer' => $data['print_footer'] ?: null,
            'company.country' => $data['country'] ?: null,
            'company.rex_number' => $data['rex_number'] ?: null,
            'company.origin_statement' => $data['origin_statement'] ?: null,
            'company.bank_details' => $data['bank_details'] ?: null,
            'sales.proforma_validity_days' => $data['proforma_validity_days'],
            'tolerance.over_receipt_percent' => (string) $data['over_receipt_percent'],
            'company.logo_path' => $this->logoPath,
            'fiscal_year.start_month' => $data['fiscal_year_start_month'],
            'finance.auto_depreciation' => (bool) $data['auto_depreciation'],
            'regional.country_pack' => $data['country_pack'],
            'base_currency' => $data['base_currency'],
            'regional.timezone' => $data['timezone'],
            'regional.date_format' => $data['date_format'],
            'regional.thousands_separator' => $data['thousands_separator'],
            'regional.decimal_mark' => $data['decimal_mark'],
            'regional.week_start' => (int) $data['week_start'],
            'regional.locale' => $data['locale'],
        ]);
        if ($data['base_currency'] !== $currentBase) {
            Currency::markBase($data['base_currency']);
        }
        activity('settings')->event('updated')->withProperties(['regional' => array_intersect_key($data, array_flip(['country_pack', 'base_currency', 'timezone', 'date_format', 'thousands_separator', 'decimal_mark', 'week_start', 'locale']))])
            ->log('Changed company settings');

        $this->dispatch('toast', message: __('Settings saved.'));
    }

    /**
     * Shrinks the logo to at most 600px wide and stores it as PNG on the public disk.
     */
    private function storeLogo(TemporaryUploadedFile $file): string
    {
        $png = (new ImageManager(new Driver))
            ->read($file->getRealPath())
            ->scaleDown(width: 600)
            ->toPng();

        $path = 'company/logo-'.Str::random(8).'.png';
        Storage::disk('public')->put($path, (string) $png);

        if ($this->logoPath !== null && $this->logoPath !== $path) {
            Storage::disk('public')->delete($this->logoPath);
        }

        return $path;
    }

    public function render(): View
    {
        $pack = Regional::packs()[$this->country_pack] ?? app(Regional::class)->pack();

        return view('core::livewire.settings.company', [
            'taxFields' => $pack->taxIdFields('company'),
            'packs' => collect(Regional::packs())->map(fn ($p) => $p->name())->all(),
            'currencies' => Currency::query()->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->code => "{$c->code} · {$c->name}"])->all(),
            'baseLocked' => app(Regional::class)->baseCurrencyLocked(),
            'timezones' => array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()),
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->format('F')])->all(),
            'weekdays' => [1 => 'Monday', 6 => 'Saturday', 0 => 'Sunday'],
        ]);
    }
}
