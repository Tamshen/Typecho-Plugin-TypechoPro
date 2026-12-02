<?php
// Release tooling only. This file is not part of the install ZIP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$path = $argv[1] ?? '';
if ($argc !== 2 || !class_exists(ZipArchive::class) || !is_file($path)
    || !preg_match('/\ATypechoPro-((?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5})\.(?:0|[1-9][0-9]{0,5}))\.zip\z/', basename($path), $name)) {
    fwrite(STDERR, "Usage (PHP ZipArchive required): php code/release-manifest.php /path/to/TypechoPro-<version>.zip\n");
    exit(1);
}
$allowed = require __DIR__ . '/release-files.php';
$allowed = array_map(static fn (string $file): string => 'TypechoPro/' . $file, $allowed);

$zip = new ZipArchive();
if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
    fwrite(STDERR, "Invalid release ZIP.\n");
    exit(1);
}
$entries = [];
for ($i = 0; $i < $zip->numFiles; ++$i) {
    $file = $zip->getNameIndex($i);
    if (is_string($file) && !str_ends_with($file, '/')) $entries[] = $file;
}
sort($allowed);
sort($entries);
$entry = $zip->getFromName('TypechoPro/Plugin.php', 16384);
$zip->close();
if ($entries !== $allowed) {
    fwrite(STDERR, "Release ZIP does not match the TypechoPro distribution file list.\n");
    exit(1);
}
if (!is_string($entry) || !preg_match('/^\h*\*\h+@version\h+(\S+)\h*$/m', $entry, $info)
    || $info[1] !== $name[1] || !preg_match("/^\\h*private const VERSION = '([0-9.]+)';\\h*$/m", $entry, $asset)
    || $asset[1] !== $name[1]) {
    fwrite(STDERR, "Archive filename, plugin version and asset version do not match.\n");
    exit(1);
}
$digest = hash_file('sha256', $path);
if ($digest === false) exit(1);
echo json_encode(['version' => $name[1], 'file' => basename($path), 'sha256' => $digest], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
