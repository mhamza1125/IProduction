<?php

/*
| Vendor tool (not part of the app). Issues a licence file for one installation.
|
|   php tools/license/make-license.php --key=/safe/key.json --installation=<id from "php artisan license:show">
|       --company="Acme Sports" --edition=manufacturing --modules=purchasing,sales,delivery,production
|       [--users=10] [--support-until=2027-12-31] [--id=LIC-2026-001] --out=acme.license.json
|
| Editions and their modules: see config/editions.php.
*/

$opts = getopt('', ['key:', 'installation:', 'company:', 'edition:', 'modules:', 'users::', 'support-until::', 'id::', 'out:']);
foreach (['key', 'installation', 'company', 'edition', 'modules', 'out'] as $required) {
    if (empty($opts[$required])) {
        fwrite(STDERR, "Missing --{$required}. See the comment at the top of this file.\n");
        exit(1);
    }
}
$key = json_decode((string) file_get_contents($opts['key']), true);
if (! is_array($key) || ! isset($key['secret'])) {
    fwrite(STDERR, "The key file has no secret key.\n");
    exit(1);
}
$payload = [
    'license_id' => $opts['id'] ?? 'LIC-'.date('Ymd-His'),
    'company' => $opts['company'],
    'edition' => $opts['edition'],
    'modules' => array_values(array_filter(array_map('trim', explode(',', $opts['modules'])))),
    'user_limit' => isset($opts['users']) && $opts['users'] !== '' ? (int) $opts['users'] : null,
    'support_until' => $opts['support-until'] ?? null,
    'installation_id' => $opts['installation'],
    'issued_at' => date('c'),
];
$encoded = base64_encode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
$signature = base64_encode(sodium_crypto_sign_detached($encoded, (string) base64_decode($key['secret'], true)));
file_put_contents($opts['out'], json_encode(['payload' => $encoded, 'signature' => $signature], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo "Licence {$payload['license_id']} written to {$opts['out']}.\n";
