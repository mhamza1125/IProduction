<?php

use App\Modules\Core\Livewire\Settings\SystemHealth as HealthScreen;
use App\Modules\Core\Services\MailSettings;
use App\Modules\Core\Services\Settings;
use App\Support\Monitoring\HealthCheck;
use App\Support\Monitoring\Heartbeats;
use App\Support\Monitoring\QueueHeartbeat;
use App\Support\Monitoring\SupportBundle;
use App\Support\Monitoring\SystemHealth;
use App\Support\Monitoring\SystemMonitor;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs($this->admin = admin());
    $this->dir = storage_path('framework/testing/health-'.Str::random(6));
    File::ensureDirectoryExists($this->dir.'/backups');
    File::ensureDirectoryExists($this->dir.'/logs');
    config(['iproduction.backup.path' => $this->dir.'/backups', 'logging.channels.single.path' => $this->dir.'/logs/laravel.log', 'queue.default' => 'database']);
});

afterEach(fn () => File::deleteDirectory($this->dir));

function check(string $key): ?HealthCheck
{
    return app(SystemHealth::class)->checks()[$key] ?? null;
}

function beatAt(string $key, CarbonInterface $at, string $status = 'ok', ?string $detail = null): void
{
    DB::table('system_heartbeats')->upsert([['key' => $key, 'beat_at' => $at, 'status' => $status, 'detail' => $detail]], ['key'], ['beat_at', 'status', 'detail']);
}

function backupFile(string $dir, int $hoursAgo): void
{
    File::put($dir.'/backups/b'.$hoursAgo.'.sql.gz', 'x');
    touch($dir.'/backups/b'.$hoursAgo.'.sql.gz', now()->subHours($hoursAgo)->getTimestamp());
}

it('checks the scheduler and the queue worker by their heartbeats', function () {
    expect(check('scheduler')->status)->toBe(HealthCheck::WARNING)->and(check('queue')->status)->toBe(HealthCheck::WARNING); // never seen

    beatAt(Heartbeats::SCHEDULER, now()->subMinutes(2));
    beatAt(Heartbeats::QUEUE, now()->subMinutes(40));
    expect(check('scheduler')->status)->toBe(HealthCheck::OK)->and(check('queue')->status)->toBe(HealthCheck::FAILED);

    beatAt(Heartbeats::SCHEDULER, now()->subMinutes(30));
    expect(check('scheduler')->status)->toBe(HealthCheck::FAILED);

    (new QueueHeartbeat)->handle(app(Heartbeats::class)); // what the worker runs
    expect(check('queue')->status)->toBe(HealthCheck::OK);

    config(['queue.default' => 'sync']);
    DB::table('system_heartbeats')->delete();
    expect(check('queue')->status)->toBe(HealthCheck::OK);
});

it('checks the last backup, its restore check, disk, failed jobs and Redis use', function () {
    expect(check('backup')->status)->toBe(HealthCheck::FAILED); // none
    backupFile($this->dir, 30);
    expect(check('backup')->status)->toBe(HealthCheck::FAILED); // older than 26 hours
    backupFile($this->dir, 2);
    expect(check('backup')->status)->toBe(HealthCheck::OK);

    expect(check('backup_verify')->status)->toBe(HealthCheck::WARNING);
    beatAt(Heartbeats::BACKUP_VERIFY, now()->subDay(), 'failed', 'Tables: live 90, backup 89.');
    expect(check('backup_verify')->status)->toBe(HealthCheck::FAILED)->and(check('backup_verify')->detail)->toContain('live 90');
    beatAt(Heartbeats::BACKUP_VERIFY, now()->subDays(10));
    expect(check('backup_verify')->status)->toBe(HealthCheck::WARNING); // passed, but stale

    expect(check('disk')->status)->not->toBe(HealthCheck::FAILED);
    app(Settings::class)->set('monitoring.disk_min_gb', 1000000);
    expect(check('disk')->status)->toBe(HealthCheck::FAILED);

    expect(check('failed_jobs')->status)->toBe(HealthCheck::OK);
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);
    expect(check('failed_jobs')->status)->toBe(HealthCheck::WARNING);

    expect(check('redis'))->toBeNull(); // not used by this installation
    expect(check('database')->status)->toBe(HealthCheck::OK)->and(check('php')->status)->toBe(HealthCheck::OK)
        ->and(check('database_size')->value)->toContain('MB')->and(check('version')->value)->toBe((string) config('iproduction.version'));
});

it('summarises the last day of errors from the log, with secrets removed', function () {
    $old = now()->subDays(2)->format('Y-m-d H:i:s');
    $new = now()->subHour()->format('Y-m-d H:i:s');
    File::put($this->dir.'/logs/laravel.log', implode("\n", [
        "[{$old}] production.ERROR: old failure",
        "[{$new}] production.INFO: all fine",
        "[{$new}] production.ERROR: SQLSTATE connection refused password=hunter22 for clerk@example.com",
        '#0 stack frame line',
        "[{$new}] production.CRITICAL: disk full",
    ]));

    $errors = check('errors');
    expect($errors->status)->toBe(HealthCheck::WARNING)->and($errors->value)->toBe('2')
        ->and($errors->detail)->toContain('disk full')->not->toContain('hunter22')->not->toContain('clerk@example.com');
});

it('alerts administrators once about backup, restore check, queue and disk problems', function () {
    beatAt(Heartbeats::QUEUE, now()->subHour());
    beatAt(Heartbeats::BACKUP_VERIFY, now(), 'failed', 'restore failed');
    app(Settings::class)->set('monitoring.disk_min_gb', 1000000);

    $failed = app(SystemMonitor::class)->run();
    expect($failed)->toContain('backup', 'backup_verify', 'queue', 'disk');
    $keys = $this->admin->notifications()->get()->pluck('data.key')->all();
    expect($keys)->toContain('monitor:backup', 'monitor:backup-verify', 'monitor:queue', 'monitor:disk');

    app(SystemMonitor::class)->run(); // still unread: no duplicates
    expect($this->admin->notifications()->count())->toBe(count($keys));

    $this->artisan('system:monitor')->assertSuccessful();
});

it('notices a stopped scheduler from web requests, but not on a fresh install', function () {
    $this->get(route('dashboard'))->assertOk();
    expect($this->admin->notifications()->count())->toBe(0); // never ran: nothing to report

    Cache::forget('monitor:scheduler-web-check');
    beatAt(Heartbeats::SCHEDULER, now()->subHour());
    $this->get(route('dashboard'))->assertOk();
    expect($this->admin->notifications()->get()->pluck('data.key')->all())->toBe(['monitor:scheduler']);
});

it('fails /up when the scheduler or queue stopped, and passes on a fresh install', function () {
    $this->get('/up')->assertOk();
    beatAt(Heartbeats::SCHEDULER, now()->subHour());
    $this->get('/up')->assertStatus(500);
    beatAt(Heartbeats::SCHEDULER, now());
    beatAt(Heartbeats::QUEUE, now()->subHour());
    $this->get('/up')->assertStatus(500);
    beatAt(Heartbeats::QUEUE, now());
    $this->get('/up')->assertOk();
});

it('records the restore check result for the health screen', function () {
    $this->artisan('db:verify-backup')->assertFailed(); // no backup file in the test folder
    $last = app(Heartbeats::class)->last(Heartbeats::BACKUP_VERIFY);
    expect($last['status'])->toBe('failed')->and($last['detail'])->toContain('No backup file found');
});

it('builds a support bundle with health, versions and logs but no secrets', function () {
    $appKey = (string) config('app.key');
    expect(strlen($appKey))->toBeGreaterThan(20);
    config(['database.connections.mysql.password' => 'Db-Secret-991']);
    putenv('SOME_API_TOKEN=tok-55667788');
    app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'starttls', 'username' => 'u', 'password' => 'Smtp-Secret-123', 'from_address' => 'erp@example.test', 'from_name' => 'ERP']);
    File::put($this->dir.'/logs/laravel.log', '['.now()->format('Y-m-d H:i:s').'] production.ERROR: failed with Db-Secret-991 and Smtp-Secret-123 token tok-55667788 '
        .config('app.key').' Authorization: Bearer abc.def.ghi password: hunter22 user owner@customer.test');

    $path = app(SupportBundle::class)->build();
    $zip = new ZipArchive;
    $zip->open($path);
    $names = [];
    $all = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
        $all .= $zip->getFromIndex($i);
    }
    $zip->close();
    unlink($path);
    putenv('SOME_API_TOKEN');

    expect($names)->toContain('README.txt', 'health.json', 'environment.json', 'packages.txt', 'logs/laravel.log')
        ->and($all)->toContain('production.ERROR', '[REDACTED]', 'laravel/framework')
        ->and($all)->not->toContain('Db-Secret-991')->not->toContain('Smtp-Secret-123')->not->toContain('tok-55667788')
        ->not->toContain($appKey)->not->toContain(Str::after($appKey, 'base64:'))
        ->not->toContain('abc.def.ghi')->not->toContain('hunter22')->not->toContain('owner@customer.test');
});

it('shows system health to permitted users, saves thresholds and downloads the bundle', function () {
    $this->get(route('core.system.health'))->assertOk()->assertSee(__('Last backup'));
    $this->get(route('core.system.support-bundle'))->assertOk()->assertHeader('Content-Type', 'application/zip');

    Livewire::test(HealthScreen::class)->set('backup_max_hours', '1')->call('saveThresholds')->assertHasErrors('backup_max_hours');
    Livewire::test(HealthScreen::class)->set('backup_max_hours', '30')->call('saveThresholds')->assertHasNoErrors();
    expect(app(Settings::class)->get('monitoring.backup_max_hours'))->toBe(30);
    Livewire::test(HealthScreen::class)->call('checkNow')->assertDispatched('toast');

    $viewer = userWith(['system.view']);
    $this->actingAs($viewer)->get(route('core.system.health'))->assertOk()->assertDontSee(__('Download support bundle'));
    $this->get(route('core.system.support-bundle'))->assertForbidden();
    Livewire::actingAs($viewer)->test(HealthScreen::class)->call('saveThresholds')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('core.system.health'))->assertForbidden();
});
