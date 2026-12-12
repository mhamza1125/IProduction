<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Services\SetupWizard;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/**
 * Collects every literal __('...') string in app/ and resources/ into
 * lang/{locale}.json for translators. Existing translations are kept; new
 * strings are added with the English text (en) or an empty value (others);
 * strings no longer used are listed but kept unless --prune.
 */
class LangCatalog extends Command
{
    protected $signature = 'lang:catalog {locale=en} {--prune : Remove strings no longer used} {--path= : Output file (default lang/{locale}.json)}';

    protected $description = 'Write the translation catalog for a language';

    public function handle(): int
    {
        $locale = (string) $this->argument('locale');
        if (! preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale)) {
            $this->error('Use a language code such as en, ur or ar.');

            return self::FAILURE;
        }
        $keys = self::keys();
        $path = (string) ($this->option('path') ?: lang_path($locale.'.json'));
        $existing = File::exists($path) ? (array) json_decode((string) File::get($path), true) : [];

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = $existing[$key] ?? ($locale === 'en' ? $key : '');
        }
        $unused = array_diff(array_keys($existing), $keys);
        if (! $this->option('prune')) {
            foreach ($unused as $key) {
                $out[$key] = $existing[$key];
            }
        }
        ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $missing = count(array_filter($out, fn ($v) => $v === ''));
        $this->info(count($keys)." strings in {$path}; {$missing} not translated yet; ".count($unused).' no longer used'.($this->option('prune') ? ' (removed)' : '').'.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        $keys = [];
        $finder = Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php');
        foreach ($finder as $file) {
            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $m);
            foreach ($m[1] as $raw) {
                $keys[] = stripcslashes(str_replace(["\\'"], ["'"], $raw));
            }
        }
        // Strings shown through variables: page titles, menus, report titles, setup steps.
        foreach ($finder as $file) {
            preg_match_all("/#\\[Title\\('((?:[^'\\\\]|\\\\.)*)'\\)\\]/", $file->getContents(), $m);
            array_push($keys, ...$m[1]);
        }
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->navigation() as $item) {
                $keys[] = $item->label;
                $keys[] = $item->group;
            }
        }
        foreach (SetupWizard::STEPS as [$title, $description]) {
            $keys[] = $title;
            $keys[] = $description;
        }
        $keys = array_values(array_unique($keys));
        sort($keys, SORT_NATURAL | SORT_FLAG_CASE);

        return $keys;
    }
}
