<?php

namespace App\Modules\Sales\Livewire\Settings;

use App\Modules\Core\Services\Settings;
use App\Modules\Sales\Services\CreditControl;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Customer credit control settings (P10).
 */
#[Title('Credit control')]
class Credit extends Component
{
    public string $mode = 'warn';

    public int $overdue_days = 0;

    public function mount(Settings $settings, CreditControl $credit): void
    {
        $this->mode = $credit->mode();
        $this->overdue_days = (int) ($settings->get('credit.overdue_days') ?? 0);
    }

    public function save(Settings $settings): void
    {
        $this->authorize('settings.edit');
        $data = $this->validate(['mode' => ['required', Rule::in(array_keys(CreditControl::MODES))], 'overdue_days' => ['required', 'integer', 'between:0,365']]);
        $settings->setMany(['credit.mode' => $data['mode'], 'credit.overdue_days' => $data['overdue_days']]);
        activity('settings')->event('updated')->withProperties(['attributes' => $data])->log('Changed credit control settings');
        $this->dispatch('toast', message: __('Saved.'));
    }

    public function render(): View
    {
        return view('sales::livewire.settings.credit', ['modes' => CreditControl::MODES]);
    }
}
