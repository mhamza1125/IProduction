<?php

/*
| Vendor tool (not part of the app). Creates the Ed25519 key pair that signs
| licences and update packages.
|
|   php tools/license/keygen.php /safe/place/iproduction-signing-key.json
|
| Keep the JSON file (it holds the PRIVATE key) offline and backed up, never in
| the repository or on a client server. Put the printed public key in each
| installation's .env as LICENSE_PUBLIC_KEY (or in config/iproduction.php).
*/

$out = $argv[1] ?? null;
if ($out === null) {
    fwrite(STDERR, "Usage: php tools/license/keygen.php <output.json>\n");
    exit(1);
}
if (file_exists($out)) {
    fwrite(STDERR, "{$out} exists; refusing to overwrite a signing key.\n");
    exit(1);
}
$pair = sodium_crypto_sign_keypair();
$json = json_encode([
    'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
    'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
    'created' => date('c'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
file_put_contents($out, $json."\n");
chmod($out, 0600);
echo "Key pair written to {$out} (keep it private).\n";
echo 'Public key (LICENSE_PUBLIC_KEY): '.base64_encode(sodium_crypto_sign_publickey($pair))."\n";
