<?php

namespace App\Support\Licensing;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Offline licence handling. A licence file is JSON:
 *   {"payload": "<base64 JSON>", "signature": "<base64 Ed25519 signature of the payload string>"}
 * signed with the vendor's private key (tools/license, never in this repository) and
 * verified here with the public key (config iproduction.license.public_key).
 *
 * No licence installed: the installation runs unrestricted (all modules, the
 * `modules.enabled` setting decides) and cannot apply update packages.
 */
class Licensing
{
    private ?License $license = null;

    private ?string $error = null;

    private bool $loaded = false;

    public function publicKey(): string
    {
        return (string) config('iproduction.license.public_key');
    }

    public function path(): string
    {
        return (string) config('iproduction.license.path');
    }

    /** A random id made once per installation; licences are bound to it. */
    public function installationId(): string
    {
        $file = (string) config('iproduction.license.installation_id_path');
        if (File::exists($file)) {
            return trim((string) File::get($file));
        }
        File::ensureDirectoryExists(dirname($file), 0750);
        $id = (string) Str::uuid();
        File::put($file, $id);

        return $id;
    }

    /** Checks a licence file's contents; throws LicenseException with the reason. */
    public function verify(string $contents): License
    {
        $data = json_decode($contents, true);
        if (! is_array($data) || ! is_string($data['payload'] ?? null) || ! is_string($data['signature'] ?? null)) {
            throw new LicenseException('This is not a licence file.');
        }
        if ($this->publicKey() === '') {
            throw new LicenseException('No licence public key is configured in this installation.');
        }
        if (! Ed25519::verify($data['payload'], $data['signature'], $this->publicKey())) {
            throw new LicenseException('The licence signature is not valid (the file was changed or not issued for IProduction).');
        }
        $payload = json_decode((string) base64_decode($data['payload'], true), true);
        if (! is_array($payload)) {
            throw new LicenseException('The licence content cannot be read.');
        }
        $license = License::fromPayload($payload);
        if (! hash_equals($this->installationId(), $license->installationId)) {
            throw new LicenseException('This licence was issued for another installation (installation id '.$license->installationId.').');
        }

        return $license;
    }

    public function install(string $contents): License
    {
        $license = $this->verify($contents);
        File::ensureDirectoryExists(dirname($this->path()), 0750);
        File::put($this->path(), $contents);
        $this->forget();

        return $license;
    }

    /** The installed, valid licence, or null (none installed, or invalid: see error()). */
    public function current(): ?License
    {
        if (! $this->loaded) {
            $this->loaded = true;
            if (File::exists($this->path())) {
                try {
                    $this->license = $this->verify((string) File::get($this->path()));
                } catch (Throwable $e) {
                    $this->error = $e->getMessage();
                }
            }
        }

        return $this->license;
    }

    public function error(): ?string
    {
        $this->current();

        return $this->error;
    }

    public function installed(): bool
    {
        return File::exists($this->path());
    }

    public function forget(): void
    {
        $this->loaded = false;
        $this->license = null;
        $this->error = null;
    }
}
