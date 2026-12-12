<?php

namespace App\Modules\Core\Livewire\Settings;

use App\Support\Licensing\LicenseException;
use App\Support\Licensing\Licensing;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Version, licence, installation id and the changelog.
 */
#[Title('About')]
class About extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $licenseFile = null;

    public function installLicense(Licensing $licensing): void
    {
        $this->authorize('settings.edit');
        $this->validate(['licenseFile' => ['required', 'file', 'max:64']], [], ['licenseFile' => __('licence file')]);

        try {
            $license = $licensing->install((string) file_get_contents($this->licenseFile->getRealPath()));
        } catch (LicenseException $e) {
            $this->addError('licenseFile', $e->getMessage());

            return;
        }
        modules()->flush();
        activity('settings')->event('updated')->withProperties(['attributes' => ['license_id' => $license->licenseId, 'edition' => $license->edition, 'modules' => $license->modules]])->log('Installed licence');
        $this->reset('licenseFile');
        $this->dispatch('toast', message: __('Licence installed.'));
    }

    public function render(Licensing $licensing): View
    {
        $changelog = File::exists(base_path('CHANGELOG.md')) ? (string) File::get(base_path('CHANGELOG.md')) : '';

        return view('core::livewire.settings.about', [
            'version' => config('iproduction.version'),
            'license' => $licensing->current(),
            'licenseError' => $licensing->installed() ? $licensing->error() : null,
            'installationId' => $licensing->installationId(),
            'changelog' => Str::markdown($changelog, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
        ]);
    }
}
