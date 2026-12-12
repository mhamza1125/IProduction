<?php

namespace App\Modules\Core\Console;

use App\Support\Licensing\Licensing;
use Illuminate\Console\Command;

class LicenseShow extends Command
{
    protected $signature = 'license:show';

    protected $description = 'Show the installation id and the installed licence';

    public function handle(Licensing $licensing): int
    {
        $this->line('Installation id: '.$licensing->installationId());
        $this->line('Version: '.config('iproduction.version'));
        $license = $licensing->current();
        if ($license === null) {
            $this->warn($licensing->installed() ? 'Licence not valid: '.$licensing->error() : 'No licence installed (all modules run; updates need a licence).');

            return self::SUCCESS;
        }
        $this->table(['Field', 'Value'], [
            ['Licence', $license->licenseId], ['Company', $license->company], ['Edition', $license->edition],
            ['Modules', implode(', ', $license->modules)], ['Users', (string) ($license->userLimit ?? 'unlimited')],
            ['Support until', $license->supportUntil?->toDateString() ?? 'no end'], ['Issued', $license->issuedAt->toDateString()],
        ]);

        return self::SUCCESS;
    }
}
