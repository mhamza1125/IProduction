<?php

namespace App\Modules\Core\Services;

use App\Modules\Finance\Models\TaxCode;
use App\Support\Modules\Modules;
use Throwable;

/**
 * First-run setup checklist. Each step is done when its data shows it (e.g.
 * a chart template applied) or when an administrator marks it done; progress is
 * kept in the `setup.done` setting so the wizard can be resumed. After the
 * go-live lock (Opening) the wizard is read-only.
 */
class SetupWizard
{
    /** key => [title, description, route to the full screen or null] */
    public const STEPS = [
        'company' => ['Company profile', 'Name, address and contact details printed on documents.', 'core.settings.company'],
        'regional' => ['Regional settings', 'Country pack, base currency, timezone and date format.', 'core.settings.company'],
        'modules' => ['Modules and edition', 'Which parts of the system this company uses.', 'core.settings.modules'],
        'chart' => ['Chart of accounts', 'Start from a template; codes and names can be edited before anything is posted.', 'finance.chart-of-accounts'],
        'tax_codes' => ['Tax codes', 'Sales, purchase and withholding taxes, and the rules that pick them (load the country pack defaults, then review).', 'finance.taxes'],
        'numbering' => ['Document numbering', 'Prefixes and how numbers restart each year.', 'core.numbering'],
        'approvals' => ['Approvals', 'Which documents need a second person to approve.', 'core.settings.approvals'],
        'period_lock' => ['Period lock', 'Dates before which nothing can be posted.', 'core.settings.period-lock'],
        'users' => ['Users and roles', 'Accounts for the people who will use the system.', 'core.users.index'],
        'opening' => ['Opening balances (go-live)', 'Import balances, stock and open documents, then lock go-live.', 'opening.index'],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, bool> step => done */
    public function status(): array
    {
        $marked = (array) ($this->settings->get('setup.done') ?? []);
        $out = [];
        foreach (array_keys(self::STEPS) as $step) {
            $out[$step] = isset($marked[$step]) || $this->detected($step);
        }

        return $out;
    }

    public function done(string $step): bool
    {
        return $this->status()[$step] ?? false;
    }

    public function complete(): bool
    {
        return ! in_array(false, $this->status(), true);
    }

    /** The first step not done yet (or the last one). */
    public function next(): string
    {
        return (string) (array_search(false, $this->status(), true) ?: array_key_last(self::STEPS));
    }

    public function mark(string $step): void
    {
        if (! isset(self::STEPS[$step])) {
            return;
        }
        $marked = (array) ($this->settings->get('setup.done') ?? []);
        $marked[$step] = now()->toDateTimeString();
        $this->settings->set('setup.done', $marked);
    }

    public function readOnly(): bool
    {
        return $this->settings->get('opening.locked_at') !== null;
    }

    private function detected(string $step): bool
    {
        try {
            return match ($step) {
                'company' => (string) $this->settings->get('company.name') !== 'My Company',
                'regional' => $this->settings->get('regional.country_pack') !== null,
                'modules' => $this->settings->get('modules.enabled') !== null || app(Modules::class)->licensed(),
                'chart' => $this->settings->get('finance.coa_template') !== null,
                'tax_codes' => TaxCode::query()->exists(),
                'opening' => $this->readOnly(),
                default => false,
            };
        } catch (Throwable) {
            return false;
        }
    }
}
