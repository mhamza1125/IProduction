<?php

namespace App\Modules\Sales\Console;

use App\Modules\Sales\Services\Quotations;
use Illuminate\Console\Command;

class ExpireQuotations extends Command
{
    protected $signature = 'quotations:expire';

    protected $description = 'Mark draft and sent quotations past their validity as expired';

    public function handle(Quotations $quotations): int
    {
        $this->info($quotations->expire().' quotations expired.');

        return self::SUCCESS;
    }
}
