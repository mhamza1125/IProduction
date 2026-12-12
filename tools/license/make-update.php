<?php

/*
| Vendor tool (not part of the app). Builds a signed update package from a
| release folder (a clean checkout with vendor/ installed and assets built).
|
|   php tools/license/make-update.php --key=/safe/key.json --source=/path/to/release
|       --version=1.1.0 --min-version=1.0.0 [--released-at=2026-12-20] --out=iproduction-1.1.0.zip
|       [--delete=old/file.php,other/file.php]
|
| Everything under --source is included except .env, storage/, .git/, node_modules/, tests/.
*/

$opts = getopt('', ['key:', 'source:', 'version:', 'min-version::', 'released-at::', 'out:', 'delete::']);
foreach (['key', 'source', 'version', 'out'] as $required) {
    if (empty($opts[$required])) {
        fwrite(STDERR, "Missing --{$required}.\n");
        exit(1);
    }
}
$key = json_decode((string) file_get_contents($opts['key']), true);
$source = rtrim(realpath($opts['source']) ?: '', '/');
if (! is_array($key) || ! isset($key['secret']) || $source === '') {
    fwrite(STDERR, "Bad key file or source folder.\n");
    exit(1);
}
$skip = ['.env', 'storage/', '.git/', 'node_modules/', 'tests/', 'VERSION'];
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $rel = substr($file->getPathname(), strlen($source) + 1);
    foreach ($skip as $s) {
        if ($rel === rtrim($s, '/') || str_starts_with($rel, $s)) {
            continue 2;
        }
    }
    $files[$rel] = hash_file('sha256', $file->getPathname());
}
ksort($files);
$manifest = json_encode([
    'product' => 'iproduction', 'version' => $opts['version'], 'min_version' => $opts['min-version'] ?? null,
    'released_at' => $opts['released-at'] ?? date('Y-m-d'), 'files' => $files,
    'delete' => array_values(array_filter(explode(',', $opts['delete'] ?? ''))),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
$zip = new ZipArchive;
$zip->open($opts['out'], ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('manifest.json', (string) $manifest);
$zip->addFromString('manifest.sig', base64_encode(sodium_crypto_sign_detached((string) $manifest, (string) base64_decode($key['secret'], true))));
foreach (array_keys($files) as $rel) {
    $zip->addFile($source.'/'.$rel, 'files/'.$rel);
}
$zip->close();
echo 'Update package '.$opts['out'].' ('.count($files)." files) written.\n";
