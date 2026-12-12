<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Models\HousekeepingRun;
use App\Modules\Core\Console\BackupDatabase;
use App\Modules\Core\Services\Settings;
use App\Support\Housekeeping\Housekeeping as HousekeepingService;
use App\Support\Housekeeping\RetentionPolicy;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Retention settings and the housekeeping history (P17). */
#[Title('Housekeeping')]
class Housekeeping extends Component
{
    public string $activity_years = '3';

    public string $notifications_days = '180';

    public string $failed_jobs_days = '30';

    public string $temp_files_hours = '24';

    public function mount(RetentionPolicy $policy): void
    {
        foreach (array_keys(RetentionPolicy::DEFAULTS) as $key) {
            $this->{substr($key, strlen('retention.'))} = (string) $policy->get($key);
        }
    }

    public function save(Settings $settings): void
    {
        $this->authorize('settings.edit');
        $data = $this->validate([
            'activity_years' => ['required', 'integer', 'between:0,50'],
            'notifications_days' => ['required', 'integer', 'between:7,3650'],
            'failed_jobs_days' => ['required', 'integer', 'between:1,3650'],
            'temp_files_hours' => ['required', 'integer', 'between:1,720'],
        ]);
        $values = [];
        foreach ($data as $prop => $value) {
            $values['retention.'.$prop] = (int) $value;
        }
        $settings->setMany($values);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed retention settings');
        $this->dispatch('toast', message: __('Retention settings saved.'));
    }

    public function runNow(HousekeepingService $housekeeping): void
    {
        $this->authorize('settings.edit');
        $results = $housekeeping->run(null, 'manual');
        $removed = array_sum(array_column($results, 'removed'));
        $errors = array_filter(array_column($results, 'error'));
        $this->dispatch('toast', type: $errors ? 'error' : 'success', message: $errors
            ? __('Housekeeping finished with errors: :errors', ['errors' => implode('; ', $errors)])
            : __('Housekeeping finished: :n removed.', ['n' => $removed]));
    }

    public function render(): View
    {
        return view('core::livewire.settings.housekeeping', [
            'rules' => HousekeepingService::rules(),
            'runs' => HousekeepingRun::query()->with('user')->latest('id')->limit(60)->get(),
            'backupDays' => max(BackupDatabase::MIN_KEEP, (int) config('iproduction.backup.keep_days')),
        ]);
    }
}
