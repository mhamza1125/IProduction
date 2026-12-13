<?php

use App\Modules\Core\Services\Alerts;
use App\Support\Monitoring\Heartbeats;
use App\Support\Monitoring\QueueHeartbeat;
use Illuminate\Support\Facades\Schedule;

// Requires the cron entry: * * * * * php /path/to/artisan schedule:run

// Failures raise an alert in the app's notification bell (the system sends no email).
Schedule::command('db:backup')
    ->dailyAt((string) config('iproduction.backup.time'))
    ->onOneServer()
    ->withoutOverlapping()
    ->onFailure(fn () => app(Alerts::class)->toAdmins('Backup failed', 'The nightly database backup did not finish. Run "php artisan db:backup" on the server to see why.', key: 'backup'));

Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Monitoring (P18): heartbeats of the scheduler and the queue worker, the weekly restore
// check of the backup, and alerts about problems every 10 minutes (Settings › System health).
Schedule::call(fn () => app(Heartbeats::class)->beat(Heartbeats::SCHEDULER))->everyMinute()->name('scheduler-heartbeat')->onOneServer();
Schedule::job(new QueueHeartbeat)->everyFiveMinutes()->name('queue-heartbeat')->onOneServer();
Schedule::command('db:verify-backup')->weeklyOn(0, '04:10')->onOneServer()->withoutOverlapping();
Schedule::command('system:monitor')->everyTenMinutes()->onOneServer()->withoutOverlapping();

// Housekeeping: prunes old audit entries (never those of posted documents), read notifications,
// failed jobs, expired sessions and temporary files (Settings › Housekeeping).
Schedule::command('housekeeping:run')
    ->dailyAt('03:40')
    ->onOneServer()
    ->withoutOverlapping()
    ->onFailure(fn () => app(Alerts::class)->toAdmins('Housekeeping failed', 'A housekeeping rule failed. See Settings › Housekeeping for which one and why.', key: 'housekeeping'));

// Pay rates whose effective date has come become the employees' current rate (P23).
Schedule::command('salaries:sync')->dailyAt('00:05')->onOneServer()->withoutOverlapping();
// Attendance device files dropped in a device's folder (Y4).
Schedule::command('attendance:import')->hourly()->onOneServer()->withoutOverlapping();

// Cheques coming due in the next 3 days (P25).
Schedule::command('cheques:remind')->dailyAt('08:10')->onOneServer()->withoutOverlapping();

// Daily email summary for users who chose it (does nothing while email is off).
Schedule::command('notifications:digest')->dailyAt('17:40')->onOneServer()->withoutOverlapping();

// Quotations past their validity become Expired.
Schedule::command('quotations:expire')->dailyAt('00:20')->onOneServer()->withoutOverlapping();

// Last month's exchange revaluation on the 1st, only when FX accounting is on (Finance › Exchange Rates).
Schedule::command('fx:revalue --scheduled')
    ->monthlyOn(1, '06:20')
    ->onOneServer()
    ->withoutOverlapping()
    ->onFailure(fn () => app(Alerts::class)->toAdmins('Exchange revaluation failed', 'Last month\'s exchange revaluation was not posted (a month-end rate may be missing). Run "php artisan fx:revalue" on the server to see why.', key: 'fx-revaluation'));

// Last month's depreciation on the 1st, only when switched on in Settings › Company.
Schedule::command('assets:depreciate --scheduled')
    ->monthlyOn(1, '06:10')
    ->onOneServer()
    ->withoutOverlapping()
    ->onFailure(fn () => app(Alerts::class)->toAdmins('Depreciation failed', 'Last month\'s depreciation was not posted. Run "php artisan assets:depreciate" on the server to see why.', key: 'depreciation'));
