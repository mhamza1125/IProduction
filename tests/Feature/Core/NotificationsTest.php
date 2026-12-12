<?php

use App\Modules\Core\Livewire\Profile\NotificationSettings;
use App\Modules\Core\Livewire\Settings\Email;
use App\Modules\Core\Notifications\DailyDigest;
use App\Modules\Core\Notifications\QueuedMail;
use App\Modules\Core\Notifications\SystemAlert;
use App\Modules\Core\Services\Alerts;
use App\Modules\Core\Services\MailSettings;
use App\Modules\Core\Services\NotificationPreferences;
use App\Modules\Core\Services\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs($this->admin = admin());
});

function mailOn(): void
{
    app(MailSettings::class)->save(['enabled' => true, 'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'starttls', 'username' => 'erp', 'password' => 's3cret', 'from_address' => 'erp@example.test', 'from_name' => 'ERP']);
}

it('sends nothing by email while email is off, but alerts still reach the bell', function () {
    Notification::fake();
    app(NotificationPreferences::class)->set($this->admin, 'system_alerts', 'both');

    app(Alerts::class)->toAdmins('Backup failed', 'Disk full', 'danger', null, 'backup');

    Notification::assertSentTo($this->admin, SystemAlert::class);
    Notification::assertNotSentTo($this->admin, QueuedMail::class);
});

it('queues an email copy when email is on and the user chose it', function () {
    mailOn();
    Notification::fake();
    $prefs = app(NotificationPreferences::class);

    $prefs->set($this->admin, 'system_alerts', 'email');
    $prefs->send([$this->admin], new SystemAlert('T', 'M', 'info', null, null), 'system_alerts');
    Notification::assertNotSentTo($this->admin, SystemAlert::class);
    Notification::assertSentTo($this->admin, QueuedMail::class);

    $other = userWith([]);
    $prefs->send([$other], new SystemAlert('T', 'M', 'info', null, null), 'system_alerts');
    Notification::assertSentTo($other, SystemAlert::class); // default: in the app
    Notification::assertNotSentTo($other, QueuedMail::class);

    $prefs->set($other, 'system_alerts', 'off');
    Notification::fake();
    $prefs->send([$other], new SystemAlert('T', 'M', 'info', null, null), 'system_alerts');
    Notification::assertNothingSentTo($other);
});

it('keeps the SMTP password encrypted and never shows it back', function () {
    mailOn();
    $stored = (string) app(Settings::class)->get('mail.password');
    expect($stored)->not->toBe('s3cret')->and(Crypt::decryptString($stored))->toBe('s3cret');

    Livewire::test(Email::class)->assertSet('password', '')->assertSet('hasPassword', true)
        ->set('host', 'smtp2.example.test')->call('save')->assertHasNoErrors();
    expect(Crypt::decryptString((string) app(Settings::class)->get('mail.password')))->toBe('s3cret')
        ->and(app(Settings::class)->get('mail.host'))->toBe('smtp2.example.test');
});

it('validates the email screen and sends a test email', function () {
    Livewire::test(Email::class)->set('enabled', true)->set('host', '')->set('from_address', 'nope')->call('save')
        ->assertHasErrors(['host', 'from_address']);
    Livewire::test(Email::class)->call('sendTest')->assertHasErrors('host'); // still off

    mailOn();
    Mail::fake();
    Livewire::test(Email::class)->call('sendTest')->assertHasNoErrors()->assertDispatched('toast');
});

it('needs settings permissions for the email screen', function () {
    $this->actingAs(userWith([]))->get(route('core.settings.email'))->assertForbidden();
    $viewer = userWith(['settings.view']);
    $this->actingAs($viewer)->get(route('core.settings.email'))->assertOk();
    Livewire::actingAs($viewer)->test(Email::class)->call('save')->assertForbidden();
});

it('lets users choose their own channels on the profile', function () {
    Livewire::test(NotificationSettings::class)->assertSet('channels.system_alerts', 'in_app')
        ->set('channels.system_alerts', 'digest')->call('save')->assertHasNoErrors();
    expect(app(NotificationPreferences::class)->channel($this->admin, 'system_alerts'))->toBe('digest');

    Livewire::test(NotificationSettings::class)->set('channels.system_alerts', 'pigeon')->call('save')->assertHasErrors('channels.system_alerts');
    $this->get(route('profile'))->assertOk()->assertSee(__('Notifications'));
});

it('emails a daily digest only to users who chose it, only when email is on', function () {
    app(NotificationPreferences::class)->set($this->admin, 'system_alerts', 'digest');
    app(Alerts::class)->toAdmins('Backup failed', 'Disk full', 'danger', null, 'backup');
    expect($this->admin->notifications()->count())->toBe(1);

    Notification::fake();
    $this->artisan('notifications:digest')->assertSuccessful();
    Notification::assertNothingSent();

    mailOn();
    $other = admin(); // in_app only
    $this->artisan('notifications:digest')->assertSuccessful();
    Notification::assertSentTo($this->admin, DailyDigest::class, fn (DailyDigest $d) => count($d->items) === 1 && $d->items[0]['title'] === 'Backup failed');
    Notification::assertNotSentTo($other, DailyDigest::class);
});
