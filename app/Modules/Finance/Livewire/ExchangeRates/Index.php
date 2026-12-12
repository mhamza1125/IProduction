<?php

namespace App\Modules\Finance\Livewire\ExchangeRates;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\ExchangeRate;
use App\Modules\Finance\Models\FxRevaluation as Revaluation;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\FxRevaluation;
use App\Support\Documents\DocumentException;
use App\Support\Security\Throttle;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Exchange rates by date, CSV import, FX accounting switch and month-end revaluation (P8).
 */
#[Title('Exchange rates')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(except: '')]
    public string $currency = '';

    public string $new_currency = '';

    public string $rate_date = '';

    public string $rate = '';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $revalue_month = '';

    /** @var list<string> */
    public array $importErrors = [];

    public function mount(): void
    {
        $this->rate_date = now()->format('Y-m-d');
        $this->revalue_month = now()->subMonth()->format('Y-m');
    }

    public function saveRate(ExchangeRates $rates): void
    {
        $this->authorize('exchange_rates.create');
        $data = $this->validate([
            'new_currency' => ['required', Rule::exists('currencies', 'code')->where('is_active', true), Rule::notIn([base_currency()])],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,8'],
        ], [], ['new_currency' => 'currency']);
        $rates->set($data['new_currency'], Carbon::parse($data['rate_date']), (string) $data['rate']);
        $this->reset('rate');
        $this->dispatch('toast', message: __('Rate saved.'));
    }

    public function deleteRate(int $id): void
    {
        $this->authorize('exchange_rates.delete');
        ExchangeRate::query()->findOrFail($id)->delete();
        $this->dispatch('toast', message: __('Rate deleted.'));
    }

    public function importFile(ExchangeRates $rates): void
    {
        $this->authorize('exchange_rates.create');
        Throttle::hit('imports', static::class);
        $this->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        try {
            $result = $rates->import($this->file->getRealPath());
        } catch (DocumentException $e) {
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->importErrors = $result['errors'];
        $this->reset('file');
        $this->dispatch('toast', message: __(':n rates imported.', ['n' => $result['saved']]));
    }

    public function enableFx(ExchangeRates $rates): void
    {
        $this->authorize('exchange_rates.edit');
        try {
            $filled = $rates->enable();
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __('FX accounting is on (:n earlier journals valued).', ['n' => $filled]));
    }

    public function disableFx(Settings $settings): void
    {
        $this->authorize('exchange_rates.edit');
        $settings->set('finance.fx_accounting', false);
        activity('settings')->event('updated')->withProperties(['attributes' => ['finance.fx_accounting' => false]])->log('Turned off FX accounting');
        $this->dispatch('toast', message: __('FX accounting is off.'));
    }

    public function revalue(FxRevaluation $revaluation): void
    {
        $this->authorize('exchange_rates.post');
        $this->validate(['revalue_month' => ['required', 'date_format:Y-m']]);
        try {
            $done = $revaluation->run(Carbon::createFromFormat('!Y-m', $this->revalue_month)->endOfMonth());
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: __(':n currencies revalued.', ['n' => count($done)]));
    }

    public function render(ExchangeRates $rates): View
    {
        return view('finance::livewire.exchange-rates.index', [
            'enabled' => $rates->enabled(),
            'currencies' => Currency::query()->where('is_active', true)->where('code', '!=', base_currency())->orderBy('code')->pluck('code', 'code'),
            'rates' => ExchangeRate::query()->when($this->currency !== '', fn ($q) => $q->where('currency_code', $this->currency))->orderByDesc('rate_date')->orderBy('currency_code')->limit(200)->get(),
            'revaluations' => Revaluation::query()->orderByDesc('revaluation_date')->limit(24)->get(),
        ]);
    }
}
