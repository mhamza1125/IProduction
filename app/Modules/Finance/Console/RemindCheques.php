<?php

namespace App\Modules\Finance\Console;

use App\Models\User;
use App\Modules\Core\Services\NotificationPreferences;
use App\Modules\Finance\Notifications\ChequesDue;
use App\Modules\Finance\Services\Cheques;
use Illuminate\Console\Command;

/** Daily (P25): tells users who manage cheques which ones come due in the next 3 days. */
class RemindCheques extends Command
{
    protected $signature = 'cheques:remind {--days=3}';

    protected $description = 'Notify users who manage cheques about cheques coming due';

    public function handle(Cheques $cheques, NotificationPreferences $prefs): int
    {
        $until = now()->addDays(max(0, (int) $this->option('days')));
        $due = $cheques->dueQuery(now()->subYears(5), $until)->get();
        if ($due->isEmpty()) {
            $this->line('No cheques due.');

            return self::SUCCESS;
        }
        $users = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->can('cheques.edit'));
        $prefs->send($users, new ChequesDue($due->where('direction', 'received')->count(), $due->where('direction', 'issued')->count(), $until->format('d-m-Y')), 'cheques_due');
        $this->info($due->count().' cheques due; '.$users->count().' users notified.');

        return self::SUCCESS;
    }
}
