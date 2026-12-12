<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Core\Services\Settings;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Interface language: the user's own choice, else the company default
 * (`regional.locale`), else config('app.locale'). Strings are wrapped in __()
 * with the English text as the key; a language is added by putting
 * lang/{code}.json next to lang/en.json. Right-to-left languages get dir="rtl".
 */
final class Localization
{
    /** Languages written right to left. */
    public const RTL = ['ar', 'ur', 'fa', 'he', 'ps', 'sd', 'ug', 'yi'];

    /** Known names; any other lang/*.json shows its code. */
    public const NAMES = ['en' => 'English', 'ur' => 'اردو (Urdu)', 'ar' => 'العربية (Arabic)', 'fr' => 'Français', 'de' => 'Deutsch', 'es' => 'Español', 'tr' => 'Türkçe', 'zh' => '中文'];

    /** @return array<string, string> code => name of the languages this installation has */
    public static function available(): array
    {
        $codes = ['en'];
        foreach (File::glob(lang_path('*.json')) as $file) {
            $codes[] = basename($file, '.json');
        }
        foreach ((array) config('app.extra_locales', []) as $code) {
            $codes[] = (string) $code;
        }
        $out = [];
        foreach (array_unique($codes) as $code) {
            $out[$code] = self::NAMES[$code] ?? $code;
        }

        return $out;
    }

    public static function for(?User $user): string
    {
        $available = self::available();
        $candidates = [$user?->locale];
        try {
            $candidates[] = app(Settings::class)->get('regional.locale');
        } catch (Throwable) {
            // no settings table yet
        }
        $candidates[] = config('app.locale');
        foreach ($candidates as $code) {
            if (is_string($code) && $code !== '' && isset($available[$code])) {
                return $code;
            }
        }

        return 'en';
    }

    public static function direction(?string $locale = null): string
    {
        $code = strtolower(substr($locale ?? app()->getLocale(), 0, 2));

        return in_array($code, self::RTL, true) ? 'rtl' : 'ltr';
    }
}
