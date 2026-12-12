<?php

namespace App\Support\Licensing;

/**
 * Detached Ed25519 signatures (libsodium), keys and signatures in base64.
 * Only verification is needed in the app; signing lives in tools/license.
 */
final class Ed25519
{
    public static function verify(string $message, string $signatureB64, string $publicKeyB64): bool
    {
        $signature = base64_decode($signatureB64, true);
        $key = base64_decode($publicKeyB64, true);
        if ($signature === false || $key === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($signature, $message, $key);
    }

    /** For tools and tests: sign with a base64 secret key. */
    public static function sign(string $message, string $secretKeyB64): string
    {
        $key = base64_decode($secretKeyB64, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \InvalidArgumentException('Not an Ed25519 secret key.');
        }

        return base64_encode(sodium_crypto_sign_detached($message, $key));
    }
}
