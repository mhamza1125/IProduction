<?php

namespace App\Support\Regional;

use App\Modules\Core\Services\Settings;
use App\Support\Format;
use Closure;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Regional settings of this installation: base currency, timezone, date and
 * number format, fiscal year, week start, country and the active country pack.
 *
 * A value the company never saved comes from its country pack's defaults.
 * Everything that displays or posts in the base currency reads it from here,
 * never from a literal.
 */
class Regional
{
    /** Date formats offered in settings (PHP format => example). */
    public const DATE_FORMATS = ['d-m-Y' => '31-12-2026', 'd/m/Y' => '31/12/2026', 'd.m.Y' => '31.12.2026', 'm/d/Y' => '12/31/2026', 'Y-m-d' => '2026-12-31'];

    public const THOUSANDS_SEPARATORS = [',' => 'Comma (1,234)', '.' => 'Full stop (1.234)', ' ' => 'Space (1 234)', "'" => "Apostrophe (1'234)", '' => 'None (1234)'];

    public const DECIMAL_MARKS = ['.' => 'Full stop (0.50)', ',' => 'Comma (0,50)'];

    public const DEFAULT_PACK = 'PK';

    /** @var array<string, CountryPack>|null */
    private static ?array $packs = null;

    /**
     * Checks that lock the base currency once something is posted in it,
     * registered by modules (keyed so repeated boots don't register twice).
     *
     * @var array<string, Closure(): bool>
     */
    private static array $baseCurrencyLocks = [];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, CountryPack> key => pack, discovered from app/Support/Regional/Packs */
    public static function packs(): array
    {
        if (self::$packs !== null) {
            return self::$packs;
        }
        $found = [];
        foreach (File::glob(__DIR__.'/Packs/*.php') as $file) {
            $class = __NAMESPACE__.'\\Packs\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, CountryPack::class)) {
                $pack = new $class;
                $found[$pack->key()] = $pack;
            }
        }
        ksort($found);

        return self::$packs = $found;
    }

    public function pack(): CountryPack
    {
        $key = (string) ($this->setting('regional.country_pack') ?? self::DEFAULT_PACK);

        return self::packs()[$key] ?? self::packs()[self::DEFAULT_PACK] ?? throw new RuntimeException('No country pack installed.');
    }

    public function baseCurrency(): string
    {
        return (string) ($this->setting('base_currency') ?? $this->pack()->defaults()['currency']);
    }

    public function timezone(): string
    {
        return (string) ($this->setting('regional.timezone') ?? $this->pack()->defaults()['timezone']);
    }

    public function dateFormat(): string
    {
        $format = (string) ($this->setting('regional.date_format') ?? $this->pack()->defaults()['date_format']);

        return array_key_exists($format, self::DATE_FORMATS) ? $format : 'd-m-Y';
    }

    public function thousandsSeparator(): string
    {
        return (string) ($this->setting('regional.thousands_separator') ?? $this->pack()->defaults()['thousands_separator']);
    }

    public function decimalMark(): string
    {
        $mark = (string) ($this->setting('regional.decimal_mark') ?? $this->pack()->defaults()['decimal_mark']);

        return $mark === ',' ? ',' : '.';
    }

    public function fiscalYearStartMonth(): int
    {
        return (int) ($this->setting('fiscal_year.start_month') ?? $this->pack()->defaults()['fiscal_year_start_month']);
    }

    /** 0 = Sunday … 6 = Saturday (Carbon). */
    public function weekStart(): int
    {
        return (int) ($this->setting('regional.week_start') ?? $this->pack()->defaults()['week_start']);
    }

    public function country(): string
    {
        return (string) ($this->setting('company.country') ?? $this->pack()->defaults()['country']);
    }

    /**
     * Uses the company timezone for "today", dates and timestamps. Before
     * installation there are no settings: the config default stays.
     */
    public function applyTimezone(): void
    {
        try {
            $timezone = $this->timezone();
        } catch (Throwable) {
            return;
        }
        if (in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }
    }

    /** @param  Closure(): bool  $check  true when the base currency can no longer change */
    public static function lockBaseCurrencyWhen(string $key, Closure $check): void
    {
        self::$baseCurrencyLocks[$key] = $check;
    }

    public function baseCurrencyLocked(): bool
    {
        foreach (self::$baseCurrencyLocks as $check) {
            if ($check()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validation for pack fields stored under $prefix (e.g. "tax_ids"): rules,
     * messages and attribute names, ready for Livewire's validate().
     *
     * @param  list<PackField>  $fields
     * @param  (Closure(PackField): (object|string|null))|null  $unique  a unique rule for fields marked unique
     * @return array{0: array<string, list<mixed>>, 1: array<string, string>, 2: array<string, string>}
     */
    public static function fieldValidation(array $fields, string $prefix, ?Closure $unique = null): array
    {
        $rules = [$prefix => ['array']];
        $messages = [];
        $attributes = [];
        foreach ($fields as $field) {
            $key = "{$prefix}.{$field->key}";
            $rules[$key] = ['nullable', ...($field->type === 'date' ? ['date_format:Y-m-d'] : ['string', 'max:'.$field->maxLength]), ...$field->rules];
            if ($field->unique && $unique !== null && ($rule = $unique($field)) !== null) {
                $rules[$key][] = $rule;
            }
            if ($field->ruleMessage !== null) {
                foreach ($field->rules as $rule) {
                    $messages[$key.'.'.strtok($rule, ':')] = $field->ruleMessage;
                }
            }
            $attributes[$key] = $field->label;
        }

        return [$rules, $messages, $attributes];
    }

    /**
     * Keeps only the pack's fields, with empty values removed (NULL when none).
     *
     * @param  list<PackField>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, string>|null
     */
    public static function cleanFields(array $fields, array $values): ?array
    {
        $out = [];
        foreach ($fields as $field) {
            $value = trim((string) ($values[$field->key] ?? ''));
            if ($value !== '') {
                $out[$field->key] = $value;
            }
        }

        return $out === [] ? null : $out;
    }

    /**
     * "NTN: 1234567-8 · STRN: 17-00-1234" for printouts and lists: the pack's
     * labels with the values that are filled in.
     *
     * @param  list<PackField>  $fields
     * @param  array<string, mixed>|null  $values
     */
    public static function summary(array $fields, ?array $values, bool $printedOnly = false): string
    {
        $parts = [];
        foreach ($fields as $field) {
            if ($printedOnly && ! $field->printed) {
                continue;
            }
            $value = trim((string) ($values[$field->key] ?? ''));
            if ($value !== '') {
                $parts[] = $field->label.': '.($field->type === 'date' ? Format::date($value) : $value);
            }
        }

        return implode(' · ', $parts);
    }

    private function setting(string $key): mixed
    {
        try {
            $value = $this->settings->get($key); // cached by Settings, cleared when settings are saved
        } catch (Throwable) {
            return null; // before the settings table exists (installation)
        }

        return $value === '' && ! str_contains($key, 'separator') ? null : $value;
    }
}
