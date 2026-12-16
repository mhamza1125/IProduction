<?php

use App\Models\Activity;
use App\Models\HousekeepingRun;
use App\Modules\Core\Livewire\Settings\Housekeeping as HousekeepingScreen;
use App\Modules\Core\Notifications\SystemAlert;
use App\Modules\Core\Services\Settings;
use App\Modules\People\Models\Customer;
use App\Support\Housekeeping\Housekeeping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\TestDocument;

beforeEach(function () {
    seedBase();
    $this->actingAs($this->admin = admin());
});

function oldActivity($subject, string $text, int $yearsAgo): Activity
{
    $a = activity('test')->performedOn($subject)->log($text);
    $a->forceFill(['created_at' => now()->subYears($yearsAgo)->subDay()])->save();

    return $a;
}

it('prunes old audit entries but always keeps those of posted documents', function () {
    $customer = Customer::factory()->create();
    $posted = DB::transaction(fn () => TestDocument::create(['number' => 'TD-P', 'document_date' => '2020-01-01']));
    $posted->forceFill(['status' => 'posted', 'posted_at' => now()->subYears(5)])->saveQuietly();
    $draft = DB::transaction(fn () => TestDocument::create(['number' => 'TD-D', 'document_date' => '2020-01-01']));

    $oldCustomer = oldActivity($customer, 'old customer change', 4);
    $oldPosted = oldActivity($posted, 'old posted document', 6);
    $oldDraft = oldActivity($draft, 'old draft', 4);
    $recent = oldActivity($customer, 'recent change', 1);

    $results = app(Housekeeping::class)->run(['activity_log']);

    expect(Activity::query()->whereKey($oldCustomer->id)->exists())->toBeFalse()
        ->and(Activity::query()->whereKey($oldDraft->id)->exists())->toBeFalse()
        ->and(Activity::query()->whereKey($oldPosted->id)->exists())->toBeTrue()
        ->and(Activity::query()->whereKey($recent->id)->exists())->toBeTrue()
        ->and($results['activity_log']['removed'])->toBe(2);
});

it('keeps the audit log forever when retention is 0', function () {
    app(Settings::class)->set('retention.activity_years', 0);
    $old = oldActivity(Customer::factory()->create(), 'ancient', 20);

    app(Housekeeping::class)->run(['activity_log']);

    expect(Activity::query()->whereKey($old->id)->exists())->toBeTrue();
});

it('removes read notifications past retention and keeps unread ones', function () {
    $make = fn (?string $readAt, string $createdAt) => DB::table('notifications')->insert([
        'id' => (string) Str::uuid(), 'type' => SystemAlert::class, 'notifiable_type' => $this->admin->getMorphClass(), 'notifiable_id' => $this->admin->id,
        'data' => '{}', 'read_at' => $readAt, 'created_at' => $createdAt, 'updated_at' => $createdAt,
    ]);
    $make(now()->subDays(200)->toDateTimeString(), now()->subDays(210)->toDateTimeString()); // read long ago: removed
    $make(now()->subDays(10)->toDateTimeString(), now()->subDays(300)->toDateTimeString());  // read recently: kept
    $make(null, now()->subDays(400)->toDateTimeString());                                   // unread: kept

    expect(app(Housekeeping::class)->run(['notifications'])['notifications']['removed'])->toBe(1)
        ->and(DB::table('notifications')->count())->toBe(2);
});

it('removes old failed jobs and expired sessions', function () {
    DB::table('failed_jobs')->insert([
        ['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays(40)],
        ['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays(2)],
    ]);
    config(['session.driver' => 'database', 'session.lifetime' => 120]);
    DB::table('sessions')->insert([
        ['id' => 'expired', 'user_id' => null, 'payload' => '', 'last_activity' => now()->subHours(5)->getTimestamp()],
        ['id' => 'active', 'user_id' => null, 'payload' => '', 'last_activity' => now()->subMinutes(5)->getTimestamp()],
    ]);

    $results = app(Housekeeping::class)->run(['failed_jobs', 'sessions']);

    expect($results['failed_jobs']['removed'])->toBe(1)->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and($results['sessions']['removed'])->toBe(1)->and(DB::table('sessions')->pluck('id')->all())->toBe(['active']);
});

it('removes temporary upload and export files past their hours', function () {
    Storage::fake('local');
    // The export temp folder is real on disk: use an empty one so leftovers from other runs don't count.
    $exports = sys_get_temp_dir().'/hk-excel-'.uniqid();
    File::ensureDirectoryExists($exports);
    config(['excel.temporary_files.local_path' => $exports]);
    $dir = Storage::disk('local')->path('livewire-tmp');
    File::ensureDirectoryExists($dir);
    File::put($dir.'/old.tmp', 'x');
    touch($dir.'/old.tmp', now()->subHours(30)->getTimestamp());
    File::put($dir.'/new.tmp', 'x');

    expect(app(Housekeeping::class)->run(['temp_files'])['temp_files']['removed'])->toBe(1)
        ->and(File::exists($dir.'/old.tmp'))->toBeFalse()->and(File::exists($dir.'/new.tmp'))->toBeTrue();
});

it('records every run, keeps going after a failing rule, and alerts through the scheduled command', function () {
    Housekeeping::rule('broken', 'Broken rule', fn () => throw new RuntimeException('disk unreadable'));

    $this->artisan('housekeeping:run')->assertFailed();

    expect(HousekeepingRun::query()->where('rule', 'broken')->value('error'))->toBe('disk unreadable')
        ->and(HousekeepingRun::query()->where('rule', 'notifications')->exists())->toBeTrue()
        ->and(HousekeepingRun::query()->whereNull('user_id')->where('trigger', 'schedule')->count())->toBe(count(Housekeeping::rules()));

    // Old history is pruned too.
    HousekeepingRun::query()->create(['rule' => 'notifications', 'removed' => 1, 'trigger' => 'schedule', 'created_at' => now()->subYears(3)]);
    app(Housekeeping::class)->run(['housekeeping_runs']);
    expect(HousekeepingRun::query()->where('created_at', '<', now()->subYears(2))->exists())->toBeFalse();
})->after(fn () => (new ReflectionProperty(Housekeeping::class, 'rules'))->setValue(null, []));

it('never keeps database backups for fewer than 7 days', function () {
    $dir = storage_path('framework/testing/backups-floor');
    File::deleteDirectory($dir);
    File::ensureDirectoryExists($dir);
    config(['iproduction.backup.path' => $dir]);
    File::put($dir.'/five-days.sql.gz', 'x');
    touch($dir.'/five-days.sql.gz', now()->subDays(5)->getTimestamp());
    File::put($dir.'/ten-days.sql.gz', 'x');
    touch($dir.'/ten-days.sql.gz', now()->subDays(10)->getTimestamp());

    $this->artisan('db:backup', ['--keep' => 1])->assertSuccessful();

    expect(File::exists($dir.'/five-days.sql.gz'))->toBeTrue()->and(File::exists($dir.'/ten-days.sql.gz'))->toBeFalse();
    File::deleteDirectory($dir);
})->skip(fn () => trim((string) shell_exec('command -v mysqldump')) === '', 'mysqldump is not installed');

it('shows the retention settings and history, saves them and runs now with permission', function () {
    app(Housekeeping::class)->run(['failed_jobs']);
    $this->get(route('core.settings.housekeeping'))->assertOk()->assertSee(__('Failed queue jobs'));

    Livewire::test(HousekeepingScreen::class)->set('notifications_days', '1')->call('save')->assertHasErrors('notifications_days');
    Livewire::test(HousekeepingScreen::class)->set('activity_years', '7')->call('save')->assertHasNoErrors();
    expect(app(Settings::class)->get('retention.activity_years'))->toBe(7);

    Livewire::test(HousekeepingScreen::class)->call('runNow')->assertDispatched('toast');
    expect(HousekeepingRun::query()->where('trigger', 'manual')->where('user_id', $this->admin->id)->exists())->toBeTrue();

    $viewer = userWith(['settings.view']);
    Livewire::actingAs($viewer)->test(HousekeepingScreen::class)->call('runNow')->assertForbidden();
    $this->actingAs(userWith([]))->get(route('core.settings.housekeeping'))->assertForbidden();
});
