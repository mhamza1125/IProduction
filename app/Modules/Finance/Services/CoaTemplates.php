<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Support\Documents\DocumentException;
use Illuminate\Support\Facades\DB;

/**
 * Chart-of-accounts templates (data files in Database/Templates/coa/*.json).
 * Every template maps every system account (posting rules refer to them by
 * system_key) and may add ordinary accounts. Applying one renames/renumbers
 * the system accounts and adds the others; it is allowed only before anything
 * is posted, and the rows can be edited before applying.
 */
class CoaTemplates
{
    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, array{key: string, label: string, description: string, accounts: list<array{code: string, name: string, type: string, term: string|null, system_key: string|null}>}> */
    public function all(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__).'/Database/Templates/coa/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['key'], $data['accounts'])) {
                $out[(string) $data['key']] = $data;
            }
        }
        ksort($out);

        return $out;
    }

    /** @return list<array{code: string, name: string, type: string, term: string|null, system_key: string|null}> */
    public function accounts(string $key): array
    {
        return $this->all()[$key]['accounts'] ?? throw new DocumentException("Unknown chart of accounts template {$key}.");
    }

    public function locked(): bool
    {
        return Journal::query()->exists();
    }

    /**
     * Problems with a template's rows (empty = fine).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    public function problems(array $rows): array
    {
        $problems = [];
        $keys = array_filter(array_column($rows, 'system_key'));
        foreach (array_keys(ChartOfAccountsSeeder::ACCOUNTS) as $required) {
            if (! in_array($required, $keys, true)) {
                $problems[] = "The system account {$required} is missing.";
            }
        }
        $codes = array_map(fn ($r) => trim((string) ($r['code'] ?? '')), $rows);
        foreach (array_count_values(array_filter($codes)) as $code => $n) {
            if ($n > 1) {
                $problems[] = "Account code {$code} is used more than once.";
            }
        }
        foreach ($rows as $i => $r) {
            if (trim((string) ($r['code'] ?? '')) === '' || trim((string) ($r['name'] ?? '')) === '') {
                $problems[] = 'Row '.($i + 1).' needs a code and a name.';
            }
            if (! array_key_exists((string) ($r['type'] ?? ''), GlAccount::TYPES)) {
                $problems[] = 'Row '.($i + 1).' has an unknown account type.';
            }
        }

        return $problems;
    }

    /**
     * Applies a template (rows possibly edited on screen).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function apply(string $key, array $rows): void
    {
        if ($this->locked()) {
            throw new DocumentException('Journals are already posted; change accounts in Finance › Chart of Accounts instead.');
        }
        $this->accounts($key); // must be a known template
        if ($problems = $this->problems($rows)) {
            throw new DocumentException(implode(' ', $problems));
        }

        DB::transaction(function () use ($key, $rows) {
            // Free the codes first, so renumbering two accounts cannot collide midway.
            foreach ($rows as $r) {
                if ($r['system_key']) {
                    GlAccount::query()->where('system_key', $r['system_key'])->update(['code' => DB::raw("CONCAT('~', id)")]);
                }
            }
            foreach ($rows as $r) {
                $code = trim((string) $r['code']);
                $values = ['code' => $code, 'name' => trim((string) $r['name']), 'type' => (string) $r['type']];
                $term = in_array($r['type'], ['asset', 'liability', 'clearing'], true) ? ($r['term'] ?? 'current') : null;
                if ($r['system_key']) {
                    $account = GlAccount::query()->where('system_key', $r['system_key'])->firstOrFail();
                    if (GlAccount::query()->where('code', $code)->whereKeyNot($account->id)->exists()) {
                        throw new DocumentException("Account code {$code} already belongs to another account.");
                    }
                    $account->fill($values);
                    $account->term = $term;
                    $account->save();
                } else {
                    $account = GlAccount::query()->firstOrNew(['code' => $code]);
                    if ($account->system_key !== null) {
                        throw new DocumentException("Account code {$code} already belongs to a system account.");
                    }
                    $account->fill($values);
                    $account->term = $term;
                    $account->save();
                }
            }
            ChartOfAccountsSeeder::attachToRoots(ChartOfAccountsSeeder::roots());
            $this->settings->set('finance.coa_template', $key);
            activity('settings')->event('updated')->withProperties(['attributes' => ['coa_template' => $key, 'accounts' => count($rows)]])->log('Applied chart of accounts template');
        });
    }
}
