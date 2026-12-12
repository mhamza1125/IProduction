<?php

use App\Modules\Core\Livewire\Settings\Company;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\People\Livewire\Customers;
use App\Modules\People\Models\Customer;
use App\Support\Format;
use App\Support\Regional\Packs\GenericPack;
use App\Support\Regional\Packs\PakistanPack;
use App\Support\Regional\Regional;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
});

function useRegional(array $values): void
{
    app(Settings::class)->setMany($values);
}

it('discovers the country packs and defaults to Pakistan', function () {
    expect(array_keys(Regional::packs()))->toBe(['GENERIC', 'PK'])
        ->and(regional()->pack())->toBeInstanceOf(PakistanPack::class)
        ->and(regional()->baseCurrency())->toBe('PKR')
        ->and(regional()->timezone())->toBe('Asia/Karachi')
        ->and(regional()->dateFormat())->toBe('d-m-Y')
        ->and(Format::date('2026-12-31'))->toBe('31-12-2026')
        ->and(Format::money('1234567.5', 'PKR'))->toBe('PKR 1,234,567.50');
});

it('follows the chosen pack, date format and number format on screens and printouts', function () {
    useRegional(['regional.country_pack' => 'GENERIC', 'regional.date_format' => 'm/d/Y', 'regional.thousands_separator' => '.', 'regional.decimal_mark' => ',']);

    expect(regional()->pack())->toBeInstanceOf(GenericPack::class)
        ->and(regional()->baseCurrency())->toBe('USD')             // the pack's default until a base currency is saved
        ->and(Format::date('2026-12-31'))->toBe('12/31/2026')
        ->and(Format::money('1234567.5'))->toBe('1.234.567,50')
        ->and(Format::qty('-0.5000'))->toBe('-0,5')
        ->and(Format::datetime(Carbon::parse('2026-12-31 08:05')))->toBe('12/31/2026 08:05');

    // The date input follows the format too.
    $this->get(route('sales.orders.create'))->assertOk()->assertSee('mm/dd/yyyy', false);

    // A printout uses the pack's company identifiers and the date format.
    useRegional(['company.tax_ids' => ['tax_id' => 'EU123456789'], 'regional.date_format' => 'Y-m-d']);
    $html = view('test-print', ['title' => 'TD-1', 'forPdf' => false])->render();
    expect($html)->toContain('Tax ID: EU123456789')->not->toContain('NTN');
});

it('saves regional settings from the company screen and locks the base currency once something is posted', function () {
    Livewire::test(Company::class)
        ->set('country_pack', 'GENERIC')                              // fills in the pack's defaults
        ->assertSet('date_format', 'Y-m-d')->assertSet('timezone', 'UTC')
        ->set('base_currency', 'EUR')->set('tax_ids.tax_id', 'DE123')
        ->call('save')->assertHasNoErrors();

    expect(regional()->baseCurrency())->toBe('EUR')
        ->and(Currency::query()->where('is_base', true)->pluck('code')->all())->toBe(['EUR'])
        ->and(app(Settings::class)->get('company.tax_ids'))->toBe(['tax_id' => 'DE123']);

    // The same separator for thousands and decimals is refused.
    Livewire::test(Company::class)->set('thousands_separator', ',')->set('decimal_mark', ',')->call('save')->assertHasErrors('thousands_separator');

    // After a posting the base currency is locked.
    $cash = MoneyAccount::cashBook();
    DB::transaction(fn () => app(JournalPoster::class)->post((new JournalEntry(Carbon::parse('2026-11-01'), $cash->currency_code, 'Capital'))
        ->debit($cash, '100')->credit('owner_capital', '100')));
    Livewire::test(Company::class)->set('base_currency', 'USD')->call('save')->assertHasErrors('base_currency');
    expect(regional()->baseCurrency())->toBe('EUR');
});

it('keeps tax numbers in the pack\'s fields on customers', function () {
    Livewire::test(Customers\Form::class)->set('name', 'Buyer')->set('currency_code', 'USD')->set('tax_ids.ntn', '7654321-0')
        ->call('save')->assertHasNoErrors();
    expect(Customer::query()->where('name', 'Buyer')->value('tax_ids'))->toBe(['ntn' => '7654321-0']);

    // Under another pack the form offers that pack's field; a key the pack does not define is not stored.
    useRegional(['regional.country_pack' => 'GENERIC']);
    Livewire::test(Customers\Form::class)->assertSee('Tax ID')->set('name', 'Buyer 2')->set('currency_code', 'USD')
        ->set('tax_ids', ['tax_id' => 'GB999', 'ntn' => 'ignored'])->call('save')->assertHasNoErrors();
    expect(Customer::query()->where('name', 'Buyer 2')->value('tax_ids'))->toBe(['tax_id' => 'GB999']);
});

it('applies the company timezone', function () {
    useRegional(['regional.timezone' => 'Asia/Dubai']);
    regional()->applyTimezone(); // what the app does at boot
    expect(config('app.timezone'))->toBe('Asia/Dubai')->and(date_default_timezone_get())->toBe('Asia/Dubai');
});
