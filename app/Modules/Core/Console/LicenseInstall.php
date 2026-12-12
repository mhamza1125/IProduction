<?php

namespace App\Modules\Core\Console;

use App\Support\Licensing\LicenseException;
use App\Support\Licensing\Licensing;
use Illuminate\Console\Command;

class LicenseInstall extends Command
{
    protected $signature = 'license:install {file : The licence file received from the vendor}';

    protected $description = 'Verify and install a licence file';

    public function handle(Licensing $licensing): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("No file at {$file}.");

            return self::FAILURE;
        }
        try {
            $license = $licensing->install((string) file_get_contents($file));
        } catch (LicenseException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        activity('settings')->event('updated')->withProperties(['attributes' => ['license_id' => $license->licenseId, 'edition' => $license->edition, 'modules' => $license->modules]])->log('Installed licence');
        $this->info("Licence {$license->licenseId} for {$license->company} installed ({$license->edition}).");

        return self::SUCCESS;
    }
}
