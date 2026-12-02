<?php
// Offline updater tests, using real Typecho metadata parsing and disposable plugin directories.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

use function TypechoPlugin\TypechoPro\{pluginUpdateBlockReason, pluginUpdateExtract, pluginUpdateInstall,
    pluginUpdateIssueTicket, pluginUpdateLatest, pluginUpdateLocalVersion, pluginUpdateParseManifest, pluginUpdateParseTag, pluginUpdateReadTicket,
    pluginUpdateRemoveJob, pluginUpdateSwap, pluginUpdateValidate, pluginUpdateWithin, pluginUpdateWorkspace};

$typecho = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$typecho || !class_exists(ZipArchive::class) || !is_file($typecho . '/var/Typecho/Plugin.php')) {
    fwrite(STDERR, "Usage (PHP ZipArchive required): php code/tests/update.php /path/to/typecho [release.zip]\n");
    exit(1);
}

function pluginUpdateAssert(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}

function pluginUpdateReject(callable $test, string $expected): void
{
    try {
        $test();
    } catch (RuntimeException $error) {
        pluginUpdateAssert(str_contains($error->getMessage(), $expected), 'Unexpected rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $expected);
}

$source = dirname(__DIR__, 2);
$base = sys_get_temp_dir() . '/typecho-pro-test-' . bin2hex(random_bytes(8));
$site = $base . '/site';
$root = $site . '/usr/plugins/TypechoPro';
pluginUpdateAssert(mkdir($base, 0700) && mkdir($root . '/code', 0755, true), 'Create isolated site');
define('__TYPECHO_ROOT_DIR__', realpath($site));
$_SERVER['DOCUMENT_ROOT'] = __TYPECHO_ROOT_DIR__;
$base = realpath($base);
$root = realpath($root);
require $typecho . '/var/Typecho/Plugin.php';
copy($source . '/code/update.php', $root . '/code/update.php');
require $root . '/code/update.php';

function pluginUpdatePackage(string $target, string $source, string $version): void
{
    $zip = new ZipArchive();
    pluginUpdateAssert($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) === true, 'Create fixture ZIP');
    // Build the fixture from the same allowlist the release workflow packages.
    foreach (require $source . '/code/release-files.php' as $relative) {
        $data = file_get_contents($source . '/' . $relative);
        pluginUpdateAssert(is_string($data) && $data !== '', 'Read ' . $relative);
        if ($relative === 'Plugin.php') {
            $data = preg_replace('/@version [\d.]+/', '@version ' . $version, $data);
            $data = preg_replace("/VERSION = '[\d.]+'/", "VERSION = '$version'", $data);
        }
        pluginUpdateAssert($zip->addFromString('TypechoPro/' . $relative, $data), 'Include ' . $relative);
    }
    pluginUpdateAssert($zip->close(), 'Close fixture ZIP');
}

$work = null;
try {
    $archive = $base . '/fixture.zip';
    pluginUpdatePackage($archive, $source, '2.0.1');
    file_put_contents($root . '/Plugin.php', "<?php\n/**\n * @version 2.0.0\n */\n");
    file_put_contents($root . '/obsolete.txt', 'previous installed file');
    $digest = hash_file('sha256', $archive);
    $releaseBase = 'https://github.com/Tamshen/Typecho-Plugin-TypechoPro/releases';
    $open = static function (string $url) use ($releaseBase): array {
        pluginUpdateAssert($url === $releaseBase . '/latest', 'Use the ordinary GitHub releases link');
        return [fopen('php://memory', 'rb'), 302, $releaseBase . '/tag/v2.0.1'];
    };
    $manifest = ['version' => '2.0.1', 'file' => 'TypechoPro-2.0.1.zip', 'sha256' => $digest];
    $release = pluginUpdateLatest($open, static function (string $url, $dst, int $limit, bool $allowMissing) use ($releaseBase, $manifest): bool {
        pluginUpdateAssert($url === $releaseBase . '/download/v2.0.1/update.json', 'Pin the manifest to the resolved tag');
        pluginUpdateAssert($allowMissing && $limit === 4096, 'Expect bounded optional manifest');
        fwrite($dst, json_encode($manifest));
        return true;
    });
    pluginUpdateAssert($release === ['version' => '2.0.1', 'tag' => 'v2.0.1', 'digest' => $digest], 'Pin the matching release asset');
    $missing = pluginUpdateLatest($open, static fn () => false);
    pluginUpdateAssert($missing === ['version' => '2.0.1', 'tag' => 'v2.0.1', 'digest' => null], 'Detect version even without a manifest');
    pluginUpdateAssert(pluginUpdateParseTag('https://github.com/tamshen/typecho-plugin-typechopro/releases/tag/v2.0.1') === 'v2.0.1',
        'Accept GitHub-normalized repository casing only for the canonical path');
    pluginUpdateReject(static fn () => pluginUpdateParseTag($releaseBase . '/tag/v2.0.1-beta'), '正式发行');
    pluginUpdateReject(static fn () => pluginUpdateParseTag('https://example.invalid/releases/tag/v2.0.1'), '正式发行');
    pluginUpdateReject(static fn () => pluginUpdateParseTag($releaseBase . '-fork/tag/v2.0.1'), '正式发行');
    pluginUpdateReject(static fn () => pluginUpdateParseTag($releaseBase), '暂无可用');
    pluginUpdateReject(static fn () => pluginUpdateParseManifest('v2.0.2', json_encode($manifest)), 'update.json');
    pluginUpdateReject(static fn () => pluginUpdateParseManifest('v2.0.1', json_encode(array_replace($manifest, ['file' => 'other.zip']))), 'update.json');
    pluginUpdateReject(static fn () => pluginUpdateParseManifest('v2.0.1', json_encode(array_replace($manifest, ['sha256' => 'invalid']))), 'update.json');
    $ticket = pluginUpdateIssueTicket($release, 'test-key');
    pluginUpdateAssert((pluginUpdateReadTicket($ticket, 'test-key')['tag'] ?? null) === 'v2.0.1', 'Accept signed selection');
    pluginUpdateAssert(pluginUpdateReadTicket($ticket . '0', 'test-key') === null, 'Reject changed signature');
    pluginUpdateAssert(pluginUpdateReadTicket($ticket, 'another-session') === null, 'Reject another session');
    pluginUpdateAssert(pluginUpdateReadTicket(pluginUpdateIssueTicket($release + ['expires' => time() - 1], 'test-key'), 'test-key') === null, 'Reject expired selection');

    $fetch = static function (string $url, $dst, int $limit) use ($archive): void {
        pluginUpdateAssert(filesize($archive) < $limit, 'Expect bounded asset download');
        pluginUpdateAssert($url === 'https://github.com/Tamshen/Typecho-Plugin-TypechoPro/releases/download/v2.0.1/TypechoPro-2.0.1.zip', 'Never use metadata-provided URL');
        fwrite($dst, file_get_contents($archive));
    };
    mkdir($root . '/.git');
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), 'Git 工作区');
    rmdir($root . '/.git');
    $candidate = pluginUpdateWorkspace($root, false);
    pluginUpdateAssert(dirname($candidate) === realpath(sys_get_temp_dir()), 'Use only the PHP default temporary directory');
    pluginUpdateAssert(!file_exists($candidate) && pluginUpdateBlockReason($root) === null && !file_exists($candidate), 'Checking does not create the workspace');
    $_SERVER['DOCUMENT_ROOT'] = realpath(sys_get_temp_dir());
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '位于网站公开目录内');
    $_SERVER['DOCUMENT_ROOT'] = __TYPECHO_ROOT_DIR__;
    symlink($base, $candidate);
    try {
        pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '私有更新位置');
    } finally {
        unlink($candidate);
    }
    $work = pluginUpdateWorkspace($root);
    pluginUpdateAssert(!pluginUpdateWithin($work, __TYPECHO_ROOT_DIR__), 'Workspace is outside web root');
    mkdir($work . '/install.lock');
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '可写的普通文件');
    rmdir($work . '/install.lock');
    $lock = fopen($work . '/install.lock', 'c');
    flock($lock, LOCK_EX);
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '已有插件更新');
    fclose($lock);
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, array_replace($release, ['digest' => str_repeat('0', 64)]), $fetch), 'SHA-256 校验失败');
    pluginUpdateAssert(pluginUpdateLocalVersion($root) === '2.0.0', 'Digest failure leaves old files intact');

    $parent = dirname($root);
    chmod($parent, 0555);
    clearstatcache(true, $parent);
    try {
        if (!is_writable($parent)) {
            pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '不可写');
        }
    } finally {
        chmod($parent, 0755);
    }
    $abortMode = ignore_user_abort();
    $interrupted = static function (string $url, $stream) use ($archive): void {
        pluginUpdateAssert((bool) ignore_user_abort(), 'Client disconnect cannot abort active install');
        fwrite($stream, substr(file_get_contents($archive), 0, 32));
        throw new RuntimeException('fixture download interrupted');
    };
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $interrupted), 'fixture download interrupted');
    pluginUpdateAssert(ignore_user_abort() === $abortMode && glob($work . '/job-*') === [], 'Interrupted download restores request mode and clears staging');

    foreach (['TypechoPro/code/tests/dev.php', 'TypechoPro/.git/config', 'TypechoPro/code/../outside.php'] as $name) {
        $bad = $base . '/invalid.zip';
        $zip = new ZipArchive();
        $zip->open($bad, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($name, 'invalid archive entry');
        $zip->close();
        pluginUpdateReject(static fn () => pluginUpdateExtract($bad, $base . '/invalid'), '无效或重复');
    }
    $bad = $base . '/bad-install.zip';
    copy($archive, $bad);
    $zip = new ZipArchive();
    pluginUpdateAssert($zip->open($bad) === true, 'Open a disposable ZIP for an invalid trailing entry');
    $zip->addFromString('TypechoPro/docs/not-runtime.txt', 'development-only file');
    $zip->close();
    $invalidRelease = array_replace($release, ['digest' => hash_file('sha256', $bad)]);
    $badFetch = static function (string $url, $stream) use ($bad): void { fwrite($stream, file_get_contents($bad)); };
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $invalidRelease, $badFetch), '无效或重复');
    pluginUpdateAssert(pluginUpdateLocalVersion($root) === '2.0.0' && is_file($root . '/obsolete.txt') && glob($work . '/job-*') === [], 'Partial extraction only touched disposable staging');
    pluginUpdateExtract($archive, $root . '/fixture-stage');
    pluginUpdateReject(static fn () => pluginUpdateSwap($root, $root . '/fixture-stage/TypechoPro', $base . '/rollback', '2.0.1'), '已恢复原版本');
    pluginUpdateAssert(pluginUpdateLocalVersion($root) === '2.0.0', 'Failed swap restores the previous version');
    pluginUpdateInstall($root, $release, $fetch);
    pluginUpdateValidate($root, '2.0.1');
    $backups = glob($work . '/backup-*');
    pluginUpdateAssert(count($backups) === 1 && is_file($backups[0] . '/obsolete.txt') && !file_exists($root . '/obsolete.txt'), 'Backup and whole-directory replacement');
    pluginUpdateAssert(glob($work . '/job-*') === [], 'Temporary downloads cleaned up');
    pluginUpdateReject(static fn () => pluginUpdateInstall($root, $release, $fetch), '已不低于目标版本');

    if (isset($argv[2])) {
        pluginUpdateExtract($argv[2], $base . '/package');
        $package = $base . '/package/TypechoPro';
        $version = pluginUpdateLocalVersion($package);
        pluginUpdateAssert($version !== null, 'Release ZIP contains a stable plugin version');
        pluginUpdateValidate($package, $version);
    }
    echo "PASS: release and ticket validation, archive checks, lock, checksum, rollback and installation.\n";
} finally {
    if ($work !== null) pluginUpdateRemoveJob($work);
    pluginUpdateRemoveJob($base);
}
