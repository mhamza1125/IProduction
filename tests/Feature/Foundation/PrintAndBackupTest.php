<?php

use App\Support\Printing\Printer;
use Illuminate\Support\Facades\File;

it('renders the print layout as a PDF', function () {
    $this->actingAs(admin());

    $pdf = app(Printer::class)->pdf('test-print', ['title' => 'TD-26-0001', 'forPdf' => true])->output();

    expect(substr($pdf, 0, 4))->toBe('%PDF');
});

it('writes a compressed database backup and prunes old ones', function () {
    $dir = storage_path('framework/testing/backups');
    File::deleteDirectory($dir);
    File::ensureDirectoryExists($dir);
    config(['iproduction.backup.path' => $dir]);

    File::put($dir.'/old.sql.gz', 'x');
    touch($dir.'/old.sql.gz', now()->subDays(30)->getTimestamp());

    $this->artisan('db:backup', ['--keep' => 14])->assertSuccessful();

    $files = File::glob($dir.'/*.sql.gz');
    expect($files)->toHaveCount(1)
        ->and(gzdecode(File::get($files[0])))->toContain('CREATE TABLE `users`');

    File::deleteDirectory($dir);
})->skip(fn () => trim((string) shell_exec('command -v mysqldump')) === '', 'mysqldump is not installed');

it('copies the backup to a second disk, and alerts in the app when it cannot', function () {
    seedBase();
    $admin = admin();
    $dir = storage_path('framework/testing/backups');
    $copy = storage_path('framework/testing/backups-copy');
    File::deleteDirectory($dir);
    File::deleteDirectory($copy);
    config(['iproduction.backup.path' => $dir, 'iproduction.backup.copy_path' => $copy]);

    $this->artisan('db:backup')->assertSuccessful();
    expect(File::glob($copy.'/*.sql.gz'))->toHaveCount(1)
        ->and($admin->unreadNotifications()->count())->toBe(0);

    // A copy path that is a file, not a folder: the copy fails and an alert is raised.
    File::put($blocked = storage_path('framework/testing/not-a-folder'), 'x');
    config(['iproduction.backup.copy_path' => $blocked]);
    $this->artisan('db:backup')->assertFailed();
    expect($admin->unreadNotifications()->sole()->data['title'])->toBe('Backup copy failed');

    File::deleteDirectory($dir);
    File::deleteDirectory($copy);
    File::delete($blocked);
})->skip(fn () => trim((string) shell_exec('command -v mysqldump')) === '', 'mysqldump is not installed');

it('writes the backup with PHP where programs cannot be started', function () {
    seedBase();
    $dir = storage_path('framework/testing/backups-php');
    File::deleteDirectory($dir);
    config(['iproduction.backup.path' => $dir]);

    $this->artisan('db:backup', ['--php' => true])->assertSuccessful();

    $file = collect(File::glob($dir.'/*.sql.gz'))->sole();
    $sql = gzdecode((string) file_get_contents($file));
    expect($sql)->toContain('SET FOREIGN_KEY_CHECKS=0;')
        ->toContain('CREATE TABLE `gl_accounts`')
        ->toContain('INSERT INTO `gl_accounts` VALUES')
        ->toContain("'Accounts Receivable'");
    File::deleteDirectory($dir);
});
