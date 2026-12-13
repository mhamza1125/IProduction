<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Modules\Core\Services\Settings;
use App\Support\Security\SecurityPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Company security settings (P16). */
#[Title('Security settings')]
class Security extends Component
{
    public string $csp = 'enforce';

    public string $password_min = '10';

    public bool $password_mixed_case = false;

    public bool $password_symbols = false;

    public string $lockout_attempts = '10';

    public string $lockout_minutes = '15';

    public string $idle_minutes = '120';

    public string $mobile_idle_minutes = '30';

    public bool $require_2fa = false;

    public string $require_2fa_permissions = '';

    public function mount(SecurityPolicy $policy): void
    {
        foreach (array_keys(SecurityPolicy::DEFAULTS) as $key) {
            $prop = substr($key, strlen('security.'));
            $value = $policy->get($key);
            $this->{$prop} = is_bool($this->{$prop}) ? (bool) $value : (string) $value;
        }
    }

    public function save(Settings $settings): void
    {
        $this->authorize('settings.edit');
        $data = $this->validate([
            'csp' => ['required', Rule::in(['enforce', 'report', 'off'])],
            'password_min' => ['required', 'integer', 'between:8,128'],
            'password_mixed_case' => ['boolean'],
            'password_symbols' => ['boolean'],
            'lockout_attempts' => ['required', 'integer', 'between:0,1000'],
            'lockout_minutes' => ['required', 'integer', 'between:1,10080'],
            'idle_minutes' => ['required', 'integer', 'between:5,1440'],
            'mobile_idle_minutes' => ['required', 'integer', 'between:5,1440'],
            'require_2fa' => ['boolean'],
            'require_2fa_permissions' => [Rule::requiredIf($this->require_2fa), 'nullable', 'string', 'max:1000', 'regex:/^[a-z0-9_.*,\s]*$/'],
        ], ['require_2fa_permissions.regex' => __('Use permission names separated by commas; * matches anything (e.g. users.*, *.approve).')]);

        $values = [];
        foreach ($data as $prop => $value) {
            $values['security.'.$prop] = in_array($prop, ['password_mixed_case', 'password_symbols', 'require_2fa'], true) ? (bool) $value
                : ($prop === 'csp' || $prop === 'require_2fa_permissions' ? (string) $value : (int) $value);
        }
        $settings->setMany($values);
        activity('settings')->event('updated')->withProperties(['attributes' => $values])->log('Changed security settings');
        $this->dispatch('toast', message: __('Security settings saved.'));
    }

    public function render(): View
    {
        return view('core::livewire.settings.security');
    }
}
