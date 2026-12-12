<?php

use App\Models\User;
use App\Modules\Core\Console\Install;
use App\Modules\Core\Livewire\Settings\About;
use App\Modules\Core\Livewire\Users\Form as UserForm;
use App\Support\Documents\DocumentException;
use App\Support\Install\Requirements;
use App\Support\Licensing\Ed25519;
use App\Support\Licensing\LicenseException;
use App\Support\Licensing\Licensing;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->keys = json_decode((string) file_get_contents(base_path('tests/Fixtures/license/test-keypair.json')), true);
    $this->dir = sys_get_temp_dir().'/iprod-license-'.uniqid();
    File::ensureDirectoryExists($this->dir);
    config(['iproduction.license' => ['public_key' => $this->keys['public'], 'path' => $this->dir.'/license.json', 'installation_id_path' => $this->dir.'/installation-id']]);
    app(Licensing::class)->forget();
    modules()->flush();
});

afterEach(function () {
    File::deleteDirectory($this->dir);
    app(Licensing::class)->forget();
});

/** A licence file signed with the test key. */
function licenseFile(array $overrides = [], ?string $secret = null): string
{
    $payload = array_merge([
        'license_id' => 'LIC-TEST-1', 'company' => 'Test Co', 'edition' => 'trading', 'modules' => ['purchasing', 'sales', 'delivery'],
        'user_limit' => null, 'support_until' => '2027-12-31', 'installation_id' => app(Licensing::class)->installationId(), 'issued_at' => '2026-12-01',
    ], $overrides);
    $encoded = base64_encode((string) json_encode($payload));
    $secret ??= test()->keys['secret'];

    return (string) json_encode(['payload' => $encoded, 'signature' => Ed25519::sign($encoded, $secret)]);
}

/** A signed update package in a temp file. */
function updatePackage(string $dir, array $manifest, array $files, ?string $secret = null, bool $tamper = false): string
{
    $hashes = array_map(fn ($c) => hash('sha256', $c), $files);
    $json = (string) json_encode(array_merge(['product' => 'iproduction', 'version' => '1.1.0', 'min_version' => '1.0.0', 'released_at' => '2027-01-15', 'files' => $hashes], $manifest));
    $path = $dir.'/update-'.uniqid().'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('manifest.json', $json);
    $zip->addFromString('manifest.sig', Ed25519::sign($json, $secret ?? test()->keys['secret']));
    foreach ($files as $name => $contents) {
        $zip->addFromString('files/'.$name, $tamper ? $contents.' changed' : $contents);
    }
    $zip->close();

    return $path;
}

it('verifies a valid licence and lets it decide the modules', function () {
    $licensing = app(Licensing::class);
    $license = $licensing->install(licenseFile());

    expect($license->company)->toBe('Test Co')->and($license->supportUntil->toDateString())->toBe('2027-12-31')
        ->and($licensing->current()?->licenseId)->toBe('LIC-TEST-1')
        ->and(modules()->enabled('production'))->toBeFalse()
        ->and(modules()->edition())->toBe('trading')
        ->and(modules()->licensed())->toBeTrue();

    // The Modules screen cannot change what the licence decides.
    expect(fn () => modules()->setEnabled(['purchasing', 'sales', 'delivery', 'production']))->toThrow(DocumentException::class, 'licence');
    $this->get(route('production.ptcs.index'))->assertNotFound();
});

it('rejects tampered, foreign-key and other-installation licences', function () {
    $licensing = app(Licensing::class);

    $tampered = json_decode(licenseFile(), true);
    $tampered['payload'] = base64_encode((string) json_encode(['license_id' => 'X', 'company' => 'Evil', 'edition' => 'all', 'modules' => [], 'installation_id' => $licensing->installationId(), 'issued_at' => '2026-01-01']));
    expect(fn () => $licensing->verify((string) json_encode($tampered)))->toThrow(LicenseException::class, 'signature');

    $otherKey = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
    expect(fn () => $licensing->verify(licenseFile([], $otherKey)))->toThrow(LicenseException::class, 'signature')
        ->and(fn () => $licensing->verify(licenseFile(['installation_id' => 'another-server'])))->toThrow(LicenseException::class, 'another installation')
        ->and(fn () => $licensing->verify('not json'))->toThrow(LicenseException::class, 'not a licence');

    // An invalid file on disk is ignored (everything runs) and its reason is shown.
    File::put(config('iproduction.license.path'), (string) json_encode($tampered));
    $licensing->forget();
    expect($licensing->current())->toBeNull()->and($licensing->error())->toContain('signature')
        ->and(modules()->enabled('production'))->toBeTrue();
});

it('keeps an expired-support licence working but blocks updates', function () {
    $licensing = app(Licensing::class);
    $licensing->install(licenseFile(['support_until' => '2026-06-30', 'modules' => ['purchasing', 'sales', 'delivery', 'production', 'payroll']]));
    expect($licensing->current()->supportActive())->toBeFalse()
        ->and(modules()->enabled('payroll'))->toBeTrue();
    $this->get(route('sales.orders.index'))->assertOk();

    $package = updatePackage($this->dir, [], ['app/Hello.php' => '<?php // new']);
    $this->artisan('iproduction:update', ['package' => $package, '--dry-run' => true])
        ->expectsOutputToContain('Support ended on 2026-06-30')->assertFailed();
});

it('enforces the licence user limit on active users', function () {
    app(Licensing::class)->install(licenseFile(['user_limit' => User::query()->where('is_active', true)->count()]));

    Livewire::test(UserForm::class)->set('name', 'One more')->set('email', 'more@example.com')->set('password', 'Secret!234Abc')->set('password_confirmation', 'Secret!234Abc')
        ->set('is_active', true)->call('save')->assertHasErrors('is_active');
    Livewire::test(UserForm::class)->set('name', 'Inactive')->set('email', 'inactive@example.com')->set('password', 'Secret!234Abc')->set('password_confirmation', 'Secret!234Abc')
        ->set('is_active', false)->call('save')->assertHasNoErrors();
});

it('checks update packages: signature, version order and file hashes', function () {
    app(Licensing::class)->install(licenseFile());
    File::put($this->dir.'/VERSION', "1.0.0\n");
    $root = ['--root' => $this->dir, '--dry-run' => true];

    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, [], ['app/A.php' => 'a'])] + $root)
        ->expectsOutputToContain('Dry run: the package is valid')->assertSuccessful();

    $otherKey = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, [], ['app/A.php' => 'a'], $otherKey)] + $root)
        ->expectsOutputToContain('signature is not valid')->assertFailed();
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, [], ['app/A.php' => 'a'], null, tamper: true)] + $root)
        ->expectsOutputToContain('missing or damaged')->assertFailed();
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, ['version' => '1.0.0'], ['app/A.php' => 'a'])] + $root)
        ->expectsOutputToContain('Updates only go forward')->assertFailed();
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, ['min_version' => '1.0.5'], ['app/A.php' => 'a'])] + $root)
        ->expectsOutputToContain('needs version 1.0.5')->assertFailed();
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, [], ['.env' => 'APP_KEY=x'])] + $root)
        ->expectsOutputToContain('may not change .env')->assertFailed();
    $this->artisan('iproduction:update', ['package' => updatePackage($this->dir, [], ['../escape.php' => 'x'])] + $root)
        ->expectsOutputToContain('unsafe path')->assertFailed();
});

it('applies an update to an installation folder and keeps the replaced files for rollback', function () {
    // Maintenance mode in this process only, so parallel tests are not affected.
    config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
    app(Licensing::class)->install(licenseFile());
    File::put($this->dir.'/VERSION', "1.0.0\n");
    File::ensureDirectoryExists($this->dir.'/app');
    File::put($this->dir.'/app/Old.php', 'old');
    File::put($this->dir.'/app/Gone.php', 'gone');

    $package = updatePackage($this->dir, ['delete' => ['app/Gone.php']], ['app/Old.php' => 'new', 'app/Added.php' => 'added']);
    $this->artisan('iproduction:update', ['package' => $package, '--root' => $this->dir, '--skip-backup' => true])
        ->expectsOutputToContain('Updated to 1.1.0')->assertSuccessful();

    expect(trim(File::get($this->dir.'/VERSION')))->toBe('1.1.0')
        ->and(File::get($this->dir.'/app/Old.php'))->toBe('new')
        ->and(File::get($this->dir.'/app/Added.php'))->toBe('added')
        ->and(File::exists($this->dir.'/app/Gone.php'))->toBeFalse()
        ->and(app()->maintenanceMode()->active())->toBeFalse();
    $rollback = collect(File::directories(storage_path('app/private/update-rollback')))->first(fn ($d) => str_contains($d, '1.0.0-to-1.1.0'));
    expect(File::get($rollback.'/files/app/Old.php'))->toBe('old')->and(File::get($rollback.'/files/app/Gone.php'))->toBe('gone');
    File::deleteDirectory($rollback);
});

it('checks server requirements and refuses to install over existing data', function () {
    $checks = app(Requirements::class)->check();
    expect(collect($checks)->pluck(0))->toContain('PHP 8.3.0 or newer', 'MySQL 8.0.0 or newer', 'PHP extension sodium')
        ->and(Requirements::passes($checks))->toBeTrue();
    $this->artisan('iproduction:check')->assertSuccessful();

    $env = $this->dir.'/.env';
    File::put($env, 'APP_KEY=base64:existing');
    $this->artisan('iproduction:install', ['--env-file' => $env, '--admin-email' => 'boss@example.com'])
        ->expectsOutputToContain('already has users')->assertFailed();
    expect(File::get($env))->toBe('APP_KEY=base64:existing');

    expect(Install::setEnv("DB_HOST=127.0.0.1\nAPP_NAME=X\n", ['DB_HOST' => 'db.local', 'DB_PASSWORD' => 'p@ss word"1']))
        ->toBe("DB_HOST=db.local\nAPP_NAME=X\nDB_PASSWORD=\"p@ss word\\\"1\"\n");
});

it('shows version, licence and changelog on Settings > About and installs a licence file there', function () {
    $this->get(route('core.settings.about'))->assertOk()->assertSee(config('iproduction.version'))->assertSee('Changelog')->assertSee('No licence installed');

    Livewire::test(About::class)->set('licenseFile', UploadedFile::fake()->createWithContent('license.json', licenseFile()))
        ->call('installLicense')->assertHasNoErrors();
    expect(app(Licensing::class)->current()?->licenseId)->toBe('LIC-TEST-1');

    Livewire::test(About::class)->set('licenseFile', UploadedFile::fake()->createWithContent('license.json', licenseFile(['installation_id' => 'x'])))
        ->call('installLicense')->assertHasErrors('licenseFile');

    $this->actingAs(userWith(['settings.view']));
    Livewire::test(About::class)->call('installLicense')->assertForbidden();
});
