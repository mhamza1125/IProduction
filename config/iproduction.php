<?php

/*
| Deployment-level settings for IProduction. Anything a company admin should
| be able to change from the UI belongs in the `settings` table instead
| (see App\Modules\Core\Services\Settings).
*/

return [

    // Installed version (the VERSION file; update packages replace it).
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0',

    // Offline licence (see docs/LICENSING.md). The public key verifies licence files
    // and update packages; the matching private key is kept by the vendor, never here.
    'license' => [
        'public_key' => env('LICENSE_PUBLIC_KEY', ''),
        'path' => env('LICENSE_PATH', storage_path('app/private/license.json')),
        'installation_id_path' => storage_path('app/private/installation-id'),
    ],

    // First Admin account, created by `php artisan db:seed`.
    // If ADMIN_PASSWORD is empty a random one is generated and printed once.
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // One-click "Sign in as demo admin" button on the login page, for showing
    // the system to prospects. It signs in this account without a password:
    // keep it off (the default) on every real customer deployment.
    'demo_login' => [
        'enabled' => (bool) env('DEMO_LOGIN', false),
        'email' => env('DEMO_LOGIN_EMAIL', env('ADMIN_EMAIL', 'admin@example.com')),
    ],

    // `php artisan db:backup` runs daily (routes/console.php).
    'backup' => [
        'path' => env('BACKUP_PATH', storage_path('app/private/backups')),
        // Optional second copy on another disk (a second drive, USB or network
        // share mounted on this machine). No cloud service is used.
        'copy_path' => env('BACKUP_COPY_PATH'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        'time' => env('BACKUP_TIME', '02:15'),
    ],

];
