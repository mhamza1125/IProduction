<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Company-wide settings stored in the `settings` table and cached.
 *
 *   app(Settings::class)->get('company.name');
 *   app(Settings::class)->set('company.name', 'Acme Industries');
 *
 * Use this for anything that differs between deployments (company name,
 * tax numbers, fiscal year) instead of hard-coding it.
 */
class Settings
{
    private const CACHE_KEY = 'core.settings';

    /** Values used when a key has never been saved. */
    public const DEFAULTS = [
        'company.name' => 'My Company',
        'company.address' => null,
        'company.phone' => null,
        'company.email' => null,
        // Tax and identity numbers of the company, keyed by the country pack's fields.
        'company.tax_ids' => null,
        'company.logo_path' => null,
        'company.invoice_terms' => null,
        'company.print_header' => null,
        'company.print_footer' => null,
        // Export documents (commercial and proforma invoices). Country, base currency,
        // fiscal year start and other regional values default from the country pack (Regional).
        'company.rex_number' => null,
        'company.origin_statement' => null,
        'company.bank_details' => null,
        'sales.proforma_validity_days' => 30,
        // Post last month's depreciation automatically on the 1st (assets:depreciate --scheduled).
        'finance.auto_depreciation' => false,
        'period_lock.date' => null,
        'period_lock.reason' => null,
        // Over-receipt tolerance in percent (Purchasing, contractor jobs, PTC over-output).
        'tolerance.over_receipt_percent' => '0',
        // Payroll (Module 11).
        'payroll.salary_day_basis' => 30,
        'payroll.daily_hours' => '8',
        'payroll.deduct_unpaid_days' => true,
        'payroll.deduct_late_hours' => true,
        'payroll.deduct_early_leave' => false,
        // Overtime = hours × hourly rate × multiplier, salaried employees only.
        'payroll.overtime_multiplier' => '1',
        // Further payroll rules: defaults are in App\Modules\Payroll\Support\PayrollPolicy::SETTINGS.
    ];

    /** @var array<string, mixed>|null */
    private ?array $loaded = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) ? $all[$key] : ($default ?? self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value): void
    {
        $this->setMany([$key => $value]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->flush();
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->loaded ??= array_replace(
            self::DEFAULTS,
            Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all()),
        );
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);
    }
}
