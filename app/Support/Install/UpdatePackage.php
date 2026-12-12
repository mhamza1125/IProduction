<?php

namespace App\Support\Install;

use App\Support\Licensing\Ed25519;
use App\Support\Licensing\License;
use App\Support\Licensing\LicenseException;
use Carbon\CarbonImmutable;
use ZipArchive;

/**
 * An update package (a .zip made by tools/license/make-update.php):
 *   manifest.json   {"product":"iproduction","version":"1.1.0","min_version":"1.0.0",
 *                    "released_at":"2026-12-20","files":{"app/…php":"<sha256>",…},"delete":["old/file.php"]}
 *   manifest.sig    base64 Ed25519 signature of manifest.json (vendor key)
 *   files/…         the new files, each checked against its sha256 in the manifest
 */
class UpdatePackage
{
    /** Paths an update never writes or deletes. */
    public const PROTECTED = ['.env', 'storage/', 'VERSION', '.git/', 'node_modules/'];

    /** @var array<string, mixed> */
    public array $manifest = [];

    private ZipArchive $zip;

    public function __construct(public readonly string $path) {}

    /**
     * Opens and checks the package: signature, product, version order, licence
     * support period and every file's hash. Throws LicenseException with the reason.
     */
    public function verify(string $publicKey, string $currentVersion, ?License $license): void
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($this->path) !== true) {
            throw new LicenseException('The update package cannot be opened.');
        }
        $manifest = $this->zip->getFromName('manifest.json');
        $signature = $this->zip->getFromName('manifest.sig');
        if ($manifest === false || $signature === false) {
            throw new LicenseException('The update package has no signed manifest.');
        }
        if ($publicKey === '' || ! Ed25519::verify($manifest, trim($signature), $publicKey)) {
            throw new LicenseException('The update package signature is not valid: it was changed or not issued by the vendor.');
        }
        $data = json_decode($manifest, true);
        if (! is_array($data) || ($data['product'] ?? null) !== 'iproduction' || ! is_string($data['version'] ?? null) || ! is_array($data['files'] ?? null)) {
            throw new LicenseException('The update manifest is not valid.');
        }
        $this->manifest = $data;

        if (version_compare($data['version'], $currentVersion, '<=')) {
            throw new LicenseException("This package is version {$data['version']}; version {$currentVersion} is installed. Updates only go forward.");
        }
        if (isset($data['min_version']) && version_compare($currentVersion, (string) $data['min_version'], '<')) {
            throw new LicenseException("Version {$data['version']} needs version {$data['min_version']} or later installed first (installed: {$currentVersion}).");
        }
        if ($license === null) {
            throw new LicenseException('Install a valid licence before updating (php artisan license:install).');
        }
        $released = CarbonImmutable::parse((string) ($data['released_at'] ?? 'now'));
        if (! $license->coversUpdate($released)) {
            throw new LicenseException('Support ended on '.$license->supportUntil?->toDateString().'; this update was released on '.$released->toDateString().'. Renew support to install it. The system keeps working and all data can still be used and exported.');
        }

        foreach ($data['files'] as $file => $hash) {
            self::assertSafePath((string) $file);
            $contents = $this->zip->getFromName('files/'.$file);
            if ($contents === false || ! hash_equals((string) $hash, hash('sha256', $contents))) {
                throw new LicenseException("The package file {$file} is missing or damaged.");
            }
        }
        foreach ((array) ($data['delete'] ?? []) as $file) {
            self::assertSafePath((string) $file);
        }
    }

    public function version(): string
    {
        return (string) $this->manifest['version'];
    }

    /** @return list<string> */
    public function files(): array
    {
        return array_map('strval', array_keys($this->manifest['files']));
    }

    /** @return list<string> */
    public function deletions(): array
    {
        return array_values(array_map('strval', (array) ($this->manifest['delete'] ?? [])));
    }

    public function contents(string $file): string
    {
        return (string) $this->zip->getFromName('files/'.$file);
    }

    private static function assertSafePath(string $file): void
    {
        $normal = str_replace('\\', '/', $file);
        if ($normal === '' || str_starts_with($normal, '/') || str_contains($normal, '..') || preg_match('/^[A-Za-z]:/', $normal)) {
            throw new LicenseException("The package contains an unsafe path: {$file}.");
        }
        foreach (self::PROTECTED as $protected) {
            if ($normal === rtrim($protected, '/') || str_starts_with($normal, $protected)) {
                throw new LicenseException("The package may not change {$file}.");
            }
        }
    }
}
