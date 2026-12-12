<?php

namespace App\Modules\Core\Livewire\Setup;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\Settings;
use App\Modules\Core\Services\SetupWizard;
use App\Modules\Finance\Services\CoaTemplates;
use App\Support\Documents\DocumentException;
use App\Support\Modules\Modules;
use App\Support\Regional\Regional;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * First-run setup: one step at a time with a checklist; resumable; read-only
 * after the go-live lock. Short steps are edited here, the rest link to their
 * full screens and are marked done.
 */
#[Title('Setup')]
class Wizard extends Component
{
    #[Url]
    public string $step = '';

    // Company profile
    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    // Regional
    public string $country_pack = '';

    public string $base_currency = '';

    public string $timezone = '';

    public string $date_format = '';

    // Modules
    public string $edition = '';

    // Chart of accounts
    public string $template = '';

    /** @var list<array{code: string, name: string, type: string, term: string|null, system_key: string|null}> */
    public array $accounts = [];

    public function mount(Settings $settings, SetupWizard $wizard, Regional $regional, Modules $modules): void
    {
        if (! isset(SetupWizard::STEPS[$this->step])) {
            $this->step = $wizard->next();
        }
        $this->name = (string) $settings->get('company.name');
        $this->address = (string) $settings->get('company.address');
        $this->phone = (string) $settings->get('company.phone');
        $this->email = (string) $settings->get('company.email');
        $this->country_pack = $regional->pack()->key();
        $this->base_currency = $regional->baseCurrency();
        $this->timezone = $regional->timezone();
        $this->date_format = $regional->dateFormat();
        $this->edition = (string) ($modules->edition() ?? '');
        $this->template = (string) ($settings->get('finance.coa_template') ?? 'manufacturing');
    }

    public function go(string $step): void
    {
        if (isset(SetupWizard::STEPS[$step])) {
            $this->step = $step;
            $this->resetValidation();
        }
    }

    private function guard(): void
    {
        $this->authorize('settings.edit');
        if (app(SetupWizard::class)->readOnly()) {
            throw new DocumentException(__('Go-live is locked: setup is read-only. Change settings on their own screens.'));
        }
    }

    public function saveCompany(Settings $settings, SetupWizard $wizard): void
    {
        $this->guard();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:150'], 'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'], 'email' => ['nullable', 'email', 'max:150'],
        ]);
        $settings->setMany(['company.name' => $data['name'], 'company.address' => $data['address'] ?: null, 'company.phone' => $data['phone'] ?: null, 'company.email' => $data['email'] ?: null]);
        $this->finish($wizard, 'company');
    }

    public function updatedCountryPack(): void
    {
        $pack = Regional::packs()[$this->country_pack] ?? null;
        if ($pack !== null) {
            $d = $pack->defaults();
            $this->timezone = $d['timezone'];
            $this->date_format = $d['date_format'];
            if (! app(Regional::class)->baseCurrencyLocked()) {
                $this->base_currency = $d['currency'];
            }
        }
    }

    public function saveRegional(Settings $settings, SetupWizard $wizard, Regional $regional): void
    {
        $this->guard();
        $data = $this->validate([
            'country_pack' => ['required', Rule::in(array_keys(Regional::packs()))],
            'base_currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'date_format' => ['required', Rule::in(array_keys(Regional::DATE_FORMATS))],
        ]);
        $currency = strtoupper($data['base_currency']);
        if ($currency !== $regional->baseCurrency() && $regional->baseCurrencyLocked()) {
            $this->addError('base_currency', __('The base currency cannot change once journals are posted.'));

            return;
        }
        if ($currency !== $regional->baseCurrency() && ! Currency::query()->where('code', $currency)->exists()) {
            $this->addError('base_currency', __('Add :code in Settings › Currencies first.', ['code' => $currency]));

            return;
        }
        $settings->setMany(['regional.country_pack' => $data['country_pack'], 'base_currency' => $currency, 'regional.timezone' => $data['timezone'], 'regional.date_format' => $data['date_format']]);
        Currency::markBase($currency);
        $this->finish($wizard, 'regional');
    }

    public function saveModules(Modules $modules, SetupWizard $wizard): void
    {
        $this->guard();
        if (! $modules->licensed()) {
            $this->validate(['edition' => ['required', Rule::in(array_keys((array) config('editions')))]]);
            $modules->setEnabled((array) config("editions.{$this->edition}.modules"));
        }
        $this->finish($wizard, 'modules');
    }

    public function loadTemplate(CoaTemplates $templates): void
    {
        $this->validate(['template' => ['required', Rule::in(array_keys($templates->all()))]]);
        $this->accounts = $templates->accounts($this->template);
    }

    public function applyChart(CoaTemplates $templates, SetupWizard $wizard): void
    {
        $this->guard();
        $this->validate([
            'template' => ['required', Rule::in(array_keys($templates->all()))],
            'accounts' => ['required', 'array'],
            'accounts.*.code' => ['required', 'string', 'max:20'],
            'accounts.*.name' => ['required', 'string', 'max:150'],
        ]);
        // Only codes and names can be edited here; types and system keys come from the template.
        $source = collect($templates->accounts($this->template))->keyBy(fn ($r) => $r['system_key'] ?? 'code:'.$r['code']);
        $rows = [];
        foreach ($this->accounts as $row) {
            $key = $row['system_key'] ?? null;
            $base = $key ? $source->get($key) : null;
            $rows[] = ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'type' => (string) ($base['type'] ?? $row['type']), 'term' => $base['term'] ?? ($row['term'] ?? null), 'system_key' => $key];
        }
        $templates->apply($this->template, $rows);
        $this->finish($wizard, 'chart');
    }

    public function markDone(string $step, SetupWizard $wizard): void
    {
        $this->guard();
        $this->finish($wizard, $step);
    }

    private function finish(SetupWizard $wizard, string $step): void
    {
        $wizard->mark($step);
        activity('settings')->event('updated')->withProperties(['attributes' => ['setup_step' => $step]])->log('Setup step completed');
        $this->dispatch('toast', message: __('Saved.'));
        $this->step = $wizard->next();
    }

    public function render(SetupWizard $wizard, CoaTemplates $templates, Regional $regional): View
    {
        // The step comes from the URL: anything unknown shows the next open step.
        if (! isset(SetupWizard::STEPS[$this->step])) {
            $this->step = $wizard->next();
        }
        if ($this->step === 'chart' && $this->accounts === [] && ! $templates->locked()) {
            $this->accounts = isset($templates->all()[$this->template]) ? $templates->accounts($this->template) : [];
        }

        return view('core::livewire.setup.wizard', [
            'steps' => SetupWizard::STEPS,
            'status' => $wizard->status(),
            'readOnly' => $wizard->readOnly(),
            'packs' => collect(Regional::packs())->map(fn ($p) => $p->name())->all(),
            'currencies' => Currency::query()->where('is_active', true)->orderBy('code')->pluck('code', 'code')->all(),
            'baseLocked' => $regional->baseCurrencyLocked(),
            'dateFormats' => Regional::DATE_FORMATS,
            'editions' => collect((array) config('editions'))->map(fn ($e) => $e['label'])->all(),
            'licensed' => app(Modules::class)->licensed(),
            'templates' => collect($templates->all())->map(fn ($t) => $t['label'])->all(),
            'templateInfo' => $templates->all()[$this->template] ?? null,
            'chartLocked' => $templates->locked(),
        ]);
    }
}
