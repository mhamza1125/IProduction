<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Support\Documents\DocumentException;
use App\Support\Modules\Modules as InstalledModules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Which optional modules this installation runs, and the matching edition.
 * Switching a module off hides it; its data stays, so switching it on again
 * needs no migration.
 */
#[Title('Modules')]
class Modules extends Component
{
    /** @var list<string> */
    public array $enabled = [];

    public function mount(InstalledModules $modules): void
    {
        $this->enabled = $modules->enabledOptional();
    }

    public function useEdition(string $edition): void
    {
        $this->authorize('settings.edit');
        $modules = config("editions.$edition.modules");
        if (is_array($modules)) {
            $this->enabled = array_values(array_map('strval', $modules));
        }
    }

    public function save(InstalledModules $modules): void
    {
        $this->authorize('settings.edit');
        $this->validate([
            'enabled' => ['array'],
            'enabled.*' => ['string', Rule::in(array_keys($modules->optional()))],
        ]);

        $before = $modules->enabledOptional();
        try {
            $modules->setEnabled($this->enabled);
        } catch (DocumentException $e) {
            $this->addError('enabled', $e->getMessage());

            return;
        }
        $this->enabled = $modules->enabledOptional();

        activity('settings')->event('updated')
            ->withProperties(['old' => ['modules' => $before], 'attributes' => ['modules' => $this->enabled]])
            ->log('Changed enabled modules');
        $this->dispatch('toast', message: __('Modules saved.'));
    }

    public function render(InstalledModules $modules): View
    {
        return view('core::livewire.settings.modules', [
            'optional' => $modules->optional(),
            'editions' => (array) config('editions'),
            'edition' => $modules->editionLabel(),
        ]);
    }
}
