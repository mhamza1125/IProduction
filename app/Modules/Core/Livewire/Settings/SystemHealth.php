<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Services\Settings;
use App\Support\Monitoring\SystemHealth as Health;
use App\Support\Monitoring\SystemMonitor;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** System health of this installation, alert thresholds and the support bundle (P18). */
#[Title('System health')]
class SystemHealth extends Component
{
    public string $disk_min_gb = '5';

    public string $backup_max_hours = '26';

    public string $verify_max_days = '8';

    public string $scheduler_max_minutes = '10';

    public string $queue_max_minutes = '15';

    public function mount(Health $health): void
    {
        foreach (array_keys(Health::DEFAULTS) as $key) {
            $this->{substr($key, strlen('monitoring.'))} = (string) $health->setting($key);
        }
    }

    public function saveThresholds(Settings $settings): void
    {
        $this->authorize('settings.edit');
        $data = $this->validate([
            'disk_min_gb' => ['required', 'integer', 'between:1,10000'],
            'backup_max_hours' => ['required', 'integer', 'between:2,720'],
            'verify_max_days' => ['required', 'integer', 'between:1,365'],
            'scheduler_max_minutes' => ['required', 'integer', 'between:2,1440'],
            'queue_max_minutes' => ['required', 'integer', 'between:6,1440'],
        ]);
        $values = [];
        foreach ($data as $key => $value) {
            $values['monitoring.'.$key] = (int) $value;
        }
        $settings->setMany($values);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed monitoring thresholds');
        $this->dispatch('toast', message: __('Alert thresholds saved.'));
    }

    /** Runs the monitor now: problems are sent as alerts like the scheduled check. */
    public function checkNow(SystemMonitor $monitor): void
    {
        $this->authorize('system.view');
        $failed = $monitor->run();
        $this->dispatch('toast', type: $failed === [] ? 'success' : 'error', message: $failed === []
            ? __('All checks passed.') : __('Problems found and sent as alerts: :list', ['list' => implode(', ', $failed)]));
    }

    public function render(Health $health): View
    {
        $checks = $health->checks();

        return view('core::livewire.settings.system-health', ['checks' => $checks, 'overall' => Health::worst($checks)]);
    }
}
