<?php

/**
 * P1: regional values come from settings and country packs. Pakistan's
 * currency and timezone may only appear in its pack (and in old migrations,
 * which describe history).
 */
it('has no hardcoded PKR or Asia/Karachi outside the Pakistan pack', function () {
    // Forward slashes on every OS, so the path checks below also work on Windows.
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $files = [];
    foreach (['app', 'config', 'resources', 'database/seeders', 'routes'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/\.(php|js)$/', (string) $file)) {
                $files[] = str_replace('\\', '/', (string) $file);
            }
        }
    }

    $offenders = [];
    foreach ($files as $file) {
        if (str_contains($file, '/Regional/Packs/') || str_contains($file, '/Migrations/')) {
            continue;
        }
        foreach (file($file) ?: [] as $i => $line) {
            // The currency list seeds PKR as one currency among others; that is data, not a default.
            if (str_contains($file, 'CoreSeeder.php') && str_contains($line, "'Pakistani Rupee'")) {
                continue;
            }
            if (preg_match('/\bPKR\b|Asia\/Karachi/', $line)) {
                $offenders[] = str_replace($root.'/', '', $file).':'.($i + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});
