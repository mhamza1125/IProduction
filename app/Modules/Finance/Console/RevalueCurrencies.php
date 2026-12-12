<?php

namespace App\Modules\Finance\Console;

use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\FxRevaluation;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RevalueCurrencies extends Command
{
    protected $signature = 'fx:revalue {month? : YYYY-MM (default: last month)} {--scheduled : Do nothing unless FX accounting is on}';

    protected $description = 'Month-end unrealized exchange revaluation (reversed on the 1st of the next month)';

    public function handle(FxRevaluation $revaluation, ExchangeRates $rates): int
    {
        if ($this->option('scheduled') && ! $rates->enabled()) {
            return self::SUCCESS;
        }
        $month = $this->argument('month') ? Carbon::createFromFormat('!Y-m', (string) $this->argument('month')) : now()->subMonth();
        try {
            $done = $revaluation->run($month->endOfMonth());
        } catch (DocumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info(count($done).' currencies revalued for '.$month->format('M Y').'.');

        return self::SUCCESS;
    }
}
