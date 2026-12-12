<?php

use App\Models\User;
use App\Modules\Core\Livewire\Settings\Security as SecurityScreen;
use App\Modules\Core\Livewire\Shared\Attachments;
use App\Modules\Core\Livewire\Users\Form as UserForm;
use App\Modules\Core\Services\Settings;
use App\Modules\People\Livewire\Customers\Index;
use App\Modules\People\Models\Customer;
use App\Modules\Purchasing\Livewire\Receipts\Index as ReceiptsIndex;
use App\Support\Documents\DocumentException;
use App\Support\Livewire\FriendlyErrors;
use App\Support\Security\Throttle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

beforeEach(function () {
    seedBase();
});

function securitySet(array $values): void
{
    app(Settings::class)->setMany($values);
}

// 1. Content-Security-Policy

it('sends an enforced Content-Security-Policy with a per-response nonce that the page scripts carry', function () {
    $this->actingAs(admin());
    $response = $this->get(route('dashboard'))->assertOk();
    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toContain("default-src 'self'", "object-src 'none'", "frame-ancestors 'self'", "base-uri 'self'", 'report-uri /csp-report')
        ->and($policy)->not->toContain("'unsafe-inline' 'nonce") // scripts: no unsafe-inline
        ->and(preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $policy, $m))->toBe(1);
    $html = $response->getContent();
    expect($html)->toContain('nonce="'.$m[1].'"')
        ->and(preg_match_all('/<script(?![^>]*nonce=)[^>]*>/', $html))->toBe(0); // every script tag carries the nonce

    $again = (string) $this->get(route('dashboard'))->headers->get('Content-Security-Policy');
    expect($again)->not->toBe($policy); // a fresh nonce each response
});

it('can report only or switch the policy off', function () {
    $this->actingAs(admin());
    securitySet(['security.csp' => 'report']);
    $r = $this->get(route('dashboard'));
    expect($r->headers->has('Content-Security-Policy'))->toBeFalse()->and($r->headers->get('Content-Security-Policy-Report-Only'))->toContain('script-src');

    securitySet(['security.csp' => 'off']);
    $r = $this->get(route('dashboard'));
    expect($r->headers->has('Content-Security-Policy'))->toBeFalse()->and($r->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

it('has no inline event handlers in Blade views (they would be blocked)', function () {
    $offenders = collect(Finder::create()->files()->in([resource_path('views'), app_path('Modules')])->name('*.blade.php'))
        ->filter(fn ($f) => preg_match('/<[a-z][^>]*\son(click|change|submit|load|input|keyup|keydown)=/i', $f->getContents()))
        ->map(fn ($f) => $f->getRelativePathname())->values()->all();
    expect($offenders)->toBe([]);
});

it('logs CSP violation reports without a session or CSRF token and rate limits them', function () {
    Log::spy();
    $body = json_encode(['csp-report' => ['violated-directive' => 'script-src', 'blocked-uri' => 'https://evil.example/x.js', 'document-uri' => 'https://erp.local/dashboard']]);
    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body)->assertNoContent();
    Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => $msg === 'Content-Security-Policy violation' && $ctx['blocked'] === 'https://evil.example/x.js')->once();

    for ($i = 0; $i < 30; $i++) {
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body);
    }
    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], $body)->assertStatus(429);
});

// 2. Rate limits

it('rate limits exports, imports and uploads per user and screen', function () {
    $this->actingAs(admin());
    for ($i = 0; $i < 10; $i++) {
        Throttle::hit('exports', 'ScreenA');
    }
    expect(fn () => Throttle::hit('exports', 'ScreenA'))->toThrow(DocumentException::class, 'Too many requests');
    Throttle::hit('exports', 'ScreenB'); // another screen is not blocked

    $this->actingAs(admin());
    Throttle::hit('exports', 'ScreenA'); // another user is not blocked
});

it('blocks an eleventh export from the same list with a message, not an error', function () {
    $this->actingAs(admin());
    $screen = Livewire::test(Index::class);
    for ($i = 0; $i < 10; $i++) {
        $screen->call('export', 'csv');
    }
    $screen->call('export', 'csv')->assertDispatched('toast');
    expect(FriendlyErrors::$last)->toBeInstanceOf(DocumentException::class);
});

it('rate limits password changes and prints', function () {
    $user = userWith([]);
    $user->forceFill(['password' => Hash::make('Correct-pass-1')])->save();
    $this->actingAs($user);
    for ($i = 0; $i < 5; $i++) {
        $this->put(route('user-password.update'), ['current_password' => 'wrong', 'password' => 'Newpass12345', 'password_confirmation' => 'Newpass12345']);
    }
    $this->put(route('user-password.update'), ['current_password' => 'Correct-pass-1', 'password' => 'Newpass12345', 'password_confirmation' => 'Newpass12345'])
        ->assertSessionHasErrorsIn('updatePassword', ['current_password']);
    expect(Hash::check('Correct-pass-1', $user->fresh()->password))->toBeTrue();

    for ($i = 0; $i < 30; $i++) {
        expect(Throttle::attempt('prints', 'print/1'))->toBeNull();
    }
    expect(Throttle::attempt('prints', 'print/1'))->toBeInt();
});

// 3. Uploads

it('strips EXIF and GPS metadata from uploaded photos and keeps attachments private', function () {
    Storage::fake('local');
    $this->actingAs(admin());
    $customer = Customer::factory()->create();

    $image = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    // Insert an APP1 Exif segment (with a GPS marker) after the SOI marker.
    $payload = "Exif\0\0".'GPSLatitude 31.5204 N;GPSLongitude 74.3587 E';
    $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    expect($jpeg)->toContain('GPSLatitude');
    $file = UploadedFile::fake()->createWithContent('photo.jpg', $jpeg);

    Livewire::test(Attachments::class, ['model' => $customer])->set('files', [$file])->call('attachFiles')->assertHasNoErrors();

    $attachment = $customer->attachments()->sole();
    $stored = Storage::disk('local')->get($attachment->path);
    expect($stored)->not->toContain('GPSLatitude')->not->toContain('Exif')
        ->and(getimagesizefromstring($stored)[0])->toBe(40)
        ->and($attachment->size)->toBe(strlen($stored))
        ->and(basename($attachment->path))->not->toBe('photo.jpg');

    $this->actingAs(userWith([]))->get(route('core.attachments.download', $attachment))->assertForbidden();
    expect(Route::has('storage.local'))->toBeFalse();
});

// 4. Object-level authorization

it('protects every signed-in route with a permission, except self-service pages', function () {
    $selfService = ['logout', 'user-profile-information.update', 'user-password.update', 'password.confirm', 'password.confirmation', 'password.confirm.store',
        'two-factor.enable', 'two-factor.confirm', 'two-factor.disable', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes', 'dashboard', 'profile', 'profile.language', 'core.inbox',
        'core.attachments.download', // checks the parent record's permission itself
    ];
    $missing = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => in_array('auth', $r->gatherMiddleware(), true))
        ->reject(fn ($r) => collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))
        ->reject(fn ($r) => in_array($r->getName(), $selfService, true))
        ->map(fn ($r) => $r->uri())->values()->all();

    expect($missing)->toBe([]);
});

it('refuses every protected screen, record, print and export to a user without permissions', function () {
    $this->actingAs(userWith([]));
    $ok = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || ! collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))) {
            continue;
        }
        $uri = preg_replace('/\{[^}]+\?\}/', '', $route->uri());
        $uri = preg_replace('/\{[^}]+\}/', '1', (string) $uri);
        $status = $this->get('/'.ltrim((string) $uri, '/'))->status();
        if (! in_array($status, [403, 404], true)) {
            $ok[] = $route->uri().' → '.$status;
        }
    }
    expect($ok)->toBe([]);
});

// 5. Mandatory two-factor sign-in

it('makes users with sensitive permissions set up two-factor sign-in when required', function () {
    securitySet(['security.require_2fa' => true, 'security.require_2fa_permissions' => 'settings.edit, users.*, *.approve']);
    $admin = userWith(['settings.view', 'settings.edit']);
    $clerk = userWith(['customers.view']);

    $this->actingAs($admin)->get(route('core.settings.company'))->assertRedirect(route('profile'));
    $this->get(route('profile'))->assertOk()->assertSee(__('Your role requires two-factor sign-in. Turn it on to use the rest of the system.'));
    $this->post(route('two-factor.enable'))->assertRedirect(); // allowed: setting it up
    $this->actingAs($clerk)->get(route('people.customers.index'))->assertOk();

    $admin->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($admin->fresh())->get(route('core.settings.company'))->assertOk();
    $this->from(route('profile'))->delete(route('two-factor.disable'))->assertRedirect(route('profile'))->assertSessionHasErrors('two_factor');
    expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();

    securitySet(['security.require_2fa' => false]);
    $this->actingAs(userWith(['settings.view', 'settings.edit']))->get(route('core.settings.company'))->assertOk();
});

// 6. Passwords and lockout

it('applies the password policy from the settings', function () {
    $this->actingAs(admin());
    $form = fn (string $password) => Livewire::test(UserForm::class)->set('name', 'New')->set('email', 'new@example.com')
        ->set('password', $password)->set('password_confirmation', $password)->set('roles', [])->call('save');

    $form('short1')->assertHasErrors('password');
    $form('onlyletterslong')->assertHasErrors('password');
    $form('longenough123')->assertHasNoErrors('password');

    securitySet(['security.password_mixed_case' => true, 'security.password_symbols' => true]);
    $form('longenough123')->assertHasErrors('password');
});

it('locks an account after repeated wrong passwords and alerts administrators', function () {
    securitySet(['security.lockout_attempts' => 3, 'security.lockout_minutes' => 15]);
    $admin = admin();
    $user = User::factory()->create(['email' => 'clerk@example.com']);

    $this->post('/login', ['login' => 'clerk@example.com', 'password' => 'wrong']);
    $this->post('/login', ['login' => 'clerk@example.com', 'password' => 'password'])->assertRedirect('/dashboard'); // success resets the count
    auth()->logout();
    expect($user->fresh()->failed_logins)->toBe(0);

    foreach (range(1, 3) as $i) {
        $this->post('/login', ['login' => 'clerk@example.com', 'password' => 'wrong']);
    }
    expect($user->fresh()->locked_until)->not->toBeNull()
        ->and($admin->notifications()->count())->toBe(1);

    // From another address, so Fortify's per-minute login throttle is not what refuses it.
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->post('/login', ['login' => 'clerk@example.com', 'password' => 'password'])
        ->assertSessionHasErrors(['login' => __('This account is locked after too many wrong passwords. Try again after :time or ask your administrator.', ['time' => $user->fresh()->locked_until->format('H:i')])]);
    $this->assertGuest();

    $this->actingAs($admin);
    Livewire::test(UserForm::class, ['user' => $user->fresh()])->assertSee(__('Unlock'))->call('unlock');
    auth()->logout();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->post('/login', ['login' => 'clerk@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
    auth()->logout();

    // A lock also expires on its own.
    foreach (range(1, 3) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.4'])->post('/login', ['login' => 'clerk@example.com', 'password' => 'wrong']);
    }
    expect($user->fresh()->locked_until)->not->toBeNull();
    $this->travel(16)->minutes();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->post('/login', ['login' => 'clerk@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
});

it('signs out other sessions when a password changes', function () {
    $user = userWith([]);
    $user->forceFill(['password' => Hash::make('Correct-pass-1')])->save();
    $token = $user->remember_token;
    DB::table('sessions')->insert([
        ['id' => 'other-browser', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'someone-else', 'user_id' => admin()->id, 'payload' => '', 'last_activity' => time()],
    ]);
    config(['session.driver' => 'database']);

    $this->actingAs($user)->put(route('user-password.update'), ['current_password' => 'Correct-pass-1', 'password' => 'Newpass12345', 'password_confirmation' => 'Newpass12345'])
        ->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'other-browser')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue()
        ->and($user->fresh()->remember_token)->not->toBe($token);
});

// 7. Sessions

it('marks the session cookie secure over HTTPS and uses the idle timeout setting', function () {
    securitySet(['security.idle_minutes' => 30]);
    $this->get('https://localhost/login')->assertOk();
    expect(config('session.secure'))->toBeTrue()->and(config('session.lifetime'))->toBe(30)
        ->and(config('session.http_only'))->toBeTrue()->and(config('session.same_site'))->toBe('lax');
});

// 8. Sensitive data in exports

it('keeps stock cost out of the goods receipt export without cost.view', function () {
    $columns = fn () => array_keys((fn () => $this->exportColumns())->call(Livewire::test(ReceiptsIndex::class)->instance()));

    $this->actingAs(userWith(['goods_receipts.view']));
    expect($columns())->not->toContain('Value');
    $this->actingAs(userWith(['goods_receipts.view', 'cost.view']));
    expect($columns())->toContain('Value');
});

// Settings screen

it('saves the security settings with validation and permissions', function () {
    $this->actingAs(admin());
    Livewire::test(SecurityScreen::class)->set('password_min', '4')->set('csp', 'maybe')->call('save')->assertHasErrors(['password_min', 'csp']);
    Livewire::test(SecurityScreen::class)->set('password_min', '12')->set('require_2fa', true)->set('require_2fa_permissions', 'users.*')->call('save')->assertHasNoErrors();
    expect(app(Settings::class)->get('security.password_min'))->toBe(12)->and(app(Settings::class)->get('security.require_2fa'))->toBeTrue();

    Livewire::actingAs(userWith(['settings.view']))->test(SecurityScreen::class)->call('save')->assertForbidden();
});

it('throttles sign-in attempts per login and address', function () {
    User::factory()->create(['email' => 'clerk@example.com']);
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['login' => 'clerk@example.com', 'password' => 'wrong']);
    }
    $this->post('/login', ['login' => 'clerk@example.com', 'password' => 'password'])->assertStatus(429);
    $this->assertGuest();
});
