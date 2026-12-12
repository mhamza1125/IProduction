<?php

namespace App\Support\Monitoring;

use App\Modules\Core\Services\Settings;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Removes secrets and personal contact details from text that leaves the
 * server (the support bundle, P18): every secret-looking value of the
 * environment and configuration (keys, passwords, tokens), the SMTP password,
 * and common patterns (password=…, Bearer tokens, base64 keys, emails).
 */
class Redactor
{
    public const MASK = '[REDACTED]';

    /** @var list<string>|null */
    private ?array $secrets = null;

    public function clean(string $text): string
    {
        foreach ($this->secrets() as $secret) {
            $text = str_replace($secret, self::MASK, $text);
        }

        return (string) preg_replace([
            '/\b(password|passwd|pwd|secret|token|api[_-]?key|key)(["\']?\s*[=:]\s*["\']?)[^\s"\'&,;]+/i',
            '/\bBearer\s+[A-Za-z0-9\-._~+\/]+=*/i',
            '/\bbase64:[A-Za-z0-9+\/=]{16,}/',
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/',
        ], ['$1$2'.self::MASK, 'Bearer '.self::MASK, self::MASK, '[email]'], $text);
    }

    /** @return list<string> longest first, so a secret containing another is masked whole */
    private function secrets(): array
    {
        if ($this->secrets !== null) {
            return $this->secrets;
        }
        $values = [config('app.key'), config('app.previous_keys'), config('database.connections.'.config('database.default').'.password'),
            config('database.redis.default.password'), config('mail.mailers.smtp.password')];
        foreach (array_merge($_ENV, $_SERVER, (array) getenv()) as $name => $value) {
            if (is_string($name) && is_string($value) && preg_match('/KEY|SECRET|PASSWORD|PASS|TOKEN|SALT|PRIVATE|CREDENTIAL/i', $name)) {
                $values[] = $value;
            }
        }
        try {
            $smtp = (string) app(Settings::class)->get('mail.password');
            $values[] = $smtp;
            $values[] = $smtp === '' ? '' : Crypt::decryptString($smtp);
        } catch (Throwable) {
        }

        $flat = [];
        array_walk_recursive($values, function ($v) use (&$flat) {
            if (is_string($v) && mb_strlen($v) >= 6 && ! in_array(strtolower($v), ['null', 'false', 'true'], true)) {
                $flat[] = $v;
            }
        });
        $flat = array_values(array_unique($flat));
        usort($flat, fn ($a, $b) => strlen($b) <=> strlen($a));

        return $this->secrets = $flat;
    }
}
