<?php

namespace App\Modules\Core\Console;

use App\Support\Housekeeping\Housekeeping;
use Illuminate\Console\Command;

/** Daily housekeeping (P17): prunes data past its retention period. */
class RunHousekeeping extends Command
{
    protected $signature = 'housekeeping:run {--rule=* : Run only these rules}';

    protected $description = 'Delete audit entries, notifications, failed jobs, sessions and temporary files past their retention period';

    public function handle(Housekeeping $housekeeping): int
    {
        $only = $this->option('rule') ?: null;
        $failed = false;
        foreach ($housekeeping->run($only, 'schedule') as $rule => $result) {
            $this->line(sprintf('%-20s %s', $rule, $result['error'] ? 'FAILED: '.$result['error'] : $result['removed'].' removed'));
            $failed = $failed || $result['error'] !== null;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
