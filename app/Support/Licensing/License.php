<?php

namespace App\Support\Licensing;

use Carbon\CarbonImmutable;

/**
 * A verified licence: who it is for, which modules, how many users and until
 * when updates (support) are included. Support ending never stops the client
 * using or exporting their data; it only blocks installing newer versions.
 */
final readonly class License
{
    /**
     * @param  list<string>  $modules  optional module keys
     */
    public function __construct(
        public string $licenseId,
        public string $company,
        public string $edition,
        public array $modules,
        public ?int $userLimit,
        public ?CarbonImmutable $supportUntil,
        public string $installationId,
        public CarbonImmutable $issuedAt,
    ) {}

    /** @param  array<string, mixed>  $p */
    public static function fromPayload(array $p): self
    {
        foreach (['license_id', 'company', 'edition', 'modules', 'installation_id', 'issued_at'] as $key) {
            if (! array_key_exists($key, $p)) {
                throw new LicenseException("The licence is missing {$key}.");
            }
        }
        if (! is_array($p['modules'])) {
            throw new LicenseException('The licence module list is not valid.');
        }

        return new self(
            licenseId: (string) $p['license_id'],
            company: (string) $p['company'],
            edition: (string) $p['edition'],
            modules: array_values(array_map('strval', $p['modules'])),
            userLimit: isset($p['user_limit']) ? (int) $p['user_limit'] : null,
            supportUntil: isset($p['support_until']) ? CarbonImmutable::parse((string) $p['support_until'])->endOfDay() : null,
            installationId: (string) $p['installation_id'],
            issuedAt: CarbonImmutable::parse((string) $p['issued_at']),
        );
    }

    /** Whether updates released on $date are covered. No end date = always. */
    public function coversUpdate(CarbonImmutable $releasedAt): bool
    {
        return $this->supportUntil === null || $releasedAt->lessThanOrEqualTo($this->supportUntil);
    }

    public function supportActive(?CarbonImmutable $on = null): bool
    {
        return $this->supportUntil === null || ($on ?? CarbonImmutable::now())->lessThanOrEqualTo($this->supportUntil);
    }
}
