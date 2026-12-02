<?php
namespace TypechoPlugin\TypechoPro;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

const PLUGIN_UPDATE_REPOSITORY = 'Tamshen/Typecho-Plugin-TypechoPro';
const PLUGIN_UPDATE_MAX_ZIP = 24 * 1024 * 1024;
const PLUGIN_UPDATE_MAX_EXTRACTED = 64 * 1024 * 1024;

function pluginUpdateVersion(string $value): ?string
{
    return preg_match('/\Av?(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\z/', $value)
        ? ltrim($value, 'v') : null;
}

function pluginUpdateLocalVersion(string $root): ?string
{
    $entry = $root . '/Plugin.php';
    if (is_link($entry) || !is_file($entry) || !is_readable($entry)) return null;
    return pluginUpdateVersion(\Typecho\Plugin::parseInfo($entry)['version']);
}

// Use GitHub's ordinary public release links; do not query the REST API or trust third-party metadata.
function pluginUpdateOpen(string $url, float $deadline): array
{
    if (!in_array('https', stream_get_wrappers(), true)) {
        throw new RuntimeException('服务器未启用 PHP HTTPS 文件访问。');
    }
    $parts = parse_url($url);
    $hosts = ['github.com', 'release-assets.githubusercontent.com', 'objects.githubusercontent.com'];
    $remaining = $deadline - microtime(true);
    if (($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', $hosts, true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
        || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || $remaining <= 0) {
        throw new RuntimeException('GitHub 地址无效，或请求已超时。');
    }
    $context = stream_context_create([
        'http' => [
            'timeout' => min(12, $remaining),
            'follow_location' => 0,
            'ignore_errors' => true,
            'user_agent' => 'Typecho-PluginUpdater'
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]
    ]);
    $input = @fopen($url, 'rb', false, $context);
    if ($input === false) throw new RuntimeException('无法连接 GitHub，请检查服务器网络后重试。');

    $status = 0;
    $location = '';
    foreach (stream_get_meta_data($input)['wrapper_data'] ?? [] as $line) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/i', $line, $matches)) {
            $status = (int) $matches[1];
            $location = '';
        } elseif (stripos($line, 'Location:') === 0) {
            $location = trim(substr($line, 9));
        }
    }
    return [$input, $status, $location];
}

function pluginUpdateRejectStatus(int $status): void
{
    if ($status === 403 || $status === 429) {
        throw new RuntimeException('GitHub 暂时限制了访问，请稍后重试。');
    }
    throw new RuntimeException('GitHub 返回异常状态，请稍后重试。');
}

function pluginUpdateFetch(string $url, $destination, int $limit, bool $allowMissing = false): bool
{
    $deadline = microtime(true) + 35;
    for ($hop = 0; $hop <= 3; $hop++) {
        [$input, $status, $location] = pluginUpdateOpen($url, $deadline);
        try {
            if (in_array($status, [301, 302, 303, 307, 308], true) && $location !== '') {
                $url = $location;
                continue;
            }
            if ($allowMissing && $status === 404) return false;
            if ($status !== 200) pluginUpdateRejectStatus($status);

            $bytes = 0;
            while (!feof($input)) {
                $chunk = fread($input, 65536);
                if ($chunk === false || ($chunk === '' && !feof($input)) || microtime(true) > $deadline) {
                    throw new RuntimeException('GitHub 响应读取失败或超时。');
                }
                $length = strlen($chunk);
                $bytes += $length;
                if ($bytes > $limit || fwrite($destination, $chunk) !== $length) {
                    throw new RuntimeException('GitHub 响应超过大小限制，或无法写入临时文件。');
                }
            }
            if (!$bytes) throw new RuntimeException('GitHub 返回了空响应。');
            return true;
        } finally {
            fclose($input);
        }
    }

    throw new RuntimeException('GitHub 下载重定向次数过多。');
}

function pluginUpdateParseTag(string $location): string
{
    $base = 'https://github.com/' . PLUGIN_UPDATE_REPOSITORY . '/releases';
    // GitHub 可能按仓库的实际大小写重定向；只对仓库路径段忽略大小写，不扩大允许的仓库。
    if (strcasecmp($location, $base) === 0 || strcasecmp($location, $base . '/') === 0) {
        throw new RuntimeException('GitHub 暂无可用的正式发行版。');
    }
    $prefix = $base . '/tag/';
    $tag = strncasecmp($location, $prefix, strlen($prefix)) === 0 ? substr($location, strlen($prefix)) : '';
    if (pluginUpdateVersion($tag) === null) {
        throw new RuntimeException('GitHub 返回的正式发行版地址或版本号无效。');
    }
    return $tag;
}

function pluginUpdateParseManifest(string $tag, string $body): array
{
    $version = pluginUpdateVersion($tag);
    $manifest = json_decode($body, true, 8);
    if ($version === null || !is_array($manifest) || ($manifest['version'] ?? null) !== $version
        || ($manifest['file'] ?? null) !== 'TypechoPro-' . $version . '.zip'
        || !is_string($manifest['sha256'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/i', $manifest['sha256'])) {
        throw new RuntimeException('update.json 的版本、安装包文件名或 SHA-256 无效。');
    }
    return ['version' => $version, 'tag' => $tag, 'digest' => strtolower($manifest['sha256'])];
}

function pluginUpdateIssueTicket(array $release, string $key): string
{
    $payload = base64_encode(json_encode($release + ['expires' => time() + 900], JSON_THROW_ON_ERROR));
    return $payload . '.' . hash_hmac('sha256', $payload, $key);
}

function pluginUpdateReadTicket(string $ticket, string $key): ?array
{
    if (strlen($ticket) > 512 || !str_contains($ticket, '.')) return null;
    [$payload, $signature] = explode('.', $ticket, 2);
    if (!hash_equals(hash_hmac('sha256', $payload, $key), $signature)) return null;
    $decoded = base64_decode($payload, true);
    $release = $decoded !== false ? json_decode($decoded, true) : null;
    if (!is_array($release) || !is_int($release['expires'] ?? null) || $release['expires'] <= time()
        || !is_string($release['tag'] ?? null) || !is_string($release['version'] ?? null)
        || pluginUpdateVersion($release['tag']) !== $release['version'] || !is_string($release['digest'] ?? null)
        || !preg_match('/\A[a-f0-9]{64}\z/', $release['digest'])) {
        return null;
    }
    return $release;
}

function pluginUpdateLatest(?callable $open = null, ?callable $fetch = null): array
{
    $open = $open ?? __NAMESPACE__ . '\\pluginUpdateOpen';
    $fetch = $fetch ?? __NAMESPACE__ . '\\pluginUpdateFetch';
    $base = 'https://github.com/' . PLUGIN_UPDATE_REPOSITORY . '/releases';
    [$input, $status, $location] = $open($base . '/latest', microtime(true) + 12);
    fclose($input);
    if ($status === 404) throw new RuntimeException('GitHub 暂无可用的正式发行版。');
    if (!in_array($status, [301, 302, 303, 307, 308], true)) pluginUpdateRejectStatus($status);
    $tag = pluginUpdateParseTag($location);

    // Pin the manifest and the ZIP to the same tag, even if a new release is published mid-check.
    $data = fopen('php://memory', 'w+b');
    try {
        if (!$fetch($base . '/download/' . $tag . '/update.json', $data, 4096, true)) {
            return ['version' => pluginUpdateVersion($tag), 'tag' => $tag, 'digest' => null];
        }
        rewind($data);
        return pluginUpdateParseManifest($tag, stream_get_contents($data));
    } finally {
        fclose($data);
    }
}

function pluginUpdateIsMounted(string $root): bool
{
    if (PHP_OS_FAMILY !== 'Linux') return false;
    $lines = @file('/proc/self/mountinfo', FILE_IGNORE_NEW_LINES);
    if ($lines === false) return true; // Cannot safely rule out a bind mount.

    foreach ($lines as $line) {
        $mount = explode(' ', $line, 6)[4] ?? '';
        $mount = preg_replace_callback('/\\\\([0-7]{3})/', static fn ($match) => chr(octdec($match[1])), $mount);
        if (pluginUpdateWithin($mount, $root)) return true;
    }
    return false;
}

function pluginUpdateBlockReason(string $root): ?string
{
    clearstatcache(true);
    $realRoot = realpath($root);
    if (basename($root) !== 'TypechoPro' || is_link($root) || $realRoot !== $root || $realRoot !== dirname(__DIR__)) {
        return '非标准安装目录或符号链接只支持检查版本，请手动更新。';
    }
    for ($dir = $realRoot; $dir !== dirname($dir); $dir = dirname($dir)) {
        if (file_exists($dir . '/.git') || is_link($dir . '/.git')) {
            return '检测到 Git 工作区，只支持检查版本。请通过 Git 更新，后台不会覆盖源码。';
        }
    }
    if (pluginUpdateIsMounted($realRoot)) return '插件目录是独立挂载点，或无法确认挂载状态，请从部署端更新。';
    if (!is_writable($realRoot) || !is_writable(dirname($realRoot))) {
        return '插件目录或其上级不可写，请从部署端更新。';
    }
    if (!class_exists('ZipArchive') || !method_exists('ZipArchive', 'open')
        || !method_exists('ZipArchive', 'getStream') || !method_exists('ZipArchive', 'getExternalAttributesIndex')) {
        return '服务器未启用可用的 PHP ZipArchive，不能在线安装，请手动更新。';
    }
    foreach (['mkdir', 'rename', 'chmod', 'flock', 'unlink', 'rmdir', 'ignore_user_abort', 'register_shutdown_function'] as $function) {
        if (!function_exists($function)) return '服务器禁用了 PHP ' . $function . '，不能在线安装，请手动更新。';
    }
    try {
        pluginUpdateLockPath(pluginUpdateWorkspace($realRoot, false));
    } catch (RuntimeException $error) {
        return $error->getMessage();
    }
    return null;
}

function pluginUpdateWithin(string $path, string $parent): bool
{
    return $path === $parent || str_starts_with($path, rtrim($parent, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
}

function pluginUpdateWorkspace(string $root, bool $create = true): string
{
    $public = @realpath(__TYPECHO_ROOT_DIR__);
    $document = @realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __TYPECHO_ROOT_DIR__);
    $site = @stat($root);
    if ($public === false || $document === false || $site === false) {
        throw new RuntimeException('无法确认网站公开目录或插件文件系统。');
    }
    $name = '.typecho-pro-update-' . substr(hash('sha256', $root), 0, 16);
    foreach (array_unique([dirname($document), dirname($public), sys_get_temp_dir()]) as $base) {
        $base = @realpath($base);
        if ($base === false) continue;
        $work = $base . DIRECTORY_SEPARATOR . $name;
        if (pluginUpdateWithin($work, $public) || pluginUpdateWithin($work, $document)) continue;
        $baseStat = @stat($base);
        if ($baseStat === false || $baseStat['dev'] !== $site['dev']) continue;
        if (is_link($work)) continue;
        if (!file_exists($work)) {
            if (!is_writable($base)) continue;
            if (!$create) return $work;
            @mkdir($work, 0700);
        }
        clearstatcache(true, $work);
        if (is_link($work) || !is_dir($work) || !is_writable($work) || (fileperms($work) & 0077) !== 0) continue;
        $workStat = @stat($work);
        if ($workStat !== false && $workStat['dev'] === $site['dev']
            && (!function_exists('posix_geteuid') || $workStat['uid'] === posix_geteuid())) return $work;
    }
    throw new RuntimeException('找不到与插件同一文件系统、且位于网站公开目录之外的私有更新位置，请手动更新。');
}

function pluginUpdateLockPath(string $work): string
{
    $lock = $work . '/install.lock';
    if (is_link($lock) || (file_exists($lock) && (!is_file($lock) || !is_writable($lock)))) {
        throw new RuntimeException('插件更新锁不是可写的普通文件，不能在线安装。');
    }
    return $lock;
}

function pluginUpdateExtract(string $file, string $stage): void
{
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('无法打开插件发布 ZIP。');

    try {
        if ($zip->numFiles < 1 || $zip->numFiles > 1024) throw new RuntimeException('插件发布包文件数量异常。');
        $seen = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if ($entry === false) throw new RuntimeException('无法读取 ZIP 文件目录。');
            $name = $entry['name'];
            $directory = str_ends_with($name, '/');
            $path = $directory ? substr($name, 0, -1) : $name;
            if (strlen($path) > 240 || !preg_match('~\ATypechoPro(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)*\z~', $path)
                || preg_match('~/(?:docs|tests?)(?:/|$)~i', $path)
                || (!$directory && $path === 'TypechoPro') || isset($seen[strtolower($path)])) {
                throw new RuntimeException('插件发布包包含无效或重复的文件路径。');
            }
            $seen[strtolower($path)] = true;
            if (!$zip->getExternalAttributesIndex($i, $os, $attributes)) {
                throw new RuntimeException('无法读取 ZIP 文件属性。');
            }
            $type = ($attributes >> 16) & 0170000;
            if ($type !== 0 && $type !== ($directory ? 0040000 : 0100000)) {
                throw new RuntimeException('插件发布包包含符号链接或其他不支持的文件。');
            }

            $target = $stage . '/' . $path;
            $parent = $directory ? $target : dirname($target);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true)) throw new RuntimeException('无法创建暂存目录。');
            if ($directory) continue;

            $size = $entry['size'];
            $total += $size;
            if ($size < 0 || $size > 12 * 1024 * 1024 || $total > PLUGIN_UPDATE_MAX_EXTRACTED) {
                throw new RuntimeException('插件发布包解压大小超过限制。');
            }
            $input = $zip->getStream($name);
            if ($input === false) throw new RuntimeException('无法读取 ZIP 内的文件。');
            try {
                $output = @fopen($target, 'xb');
                if ($output === false) throw new RuntimeException('无法写入插件暂存文件。');
                try {
                    if (stream_copy_to_stream($input, $output, $size + 1) !== $size
                        || !chmod($target, 0644)) {
                        throw new RuntimeException('插件文件解压不完整或权限设置失败。');
                    }
                } finally {
                    fclose($output);
                }
            } finally {
                fclose($input);
            }
        }
    } finally {
        $zip->close();
    }
}

function pluginUpdateValidate(string $root, string $version): void
{
    foreach ([
        'Plugin.php', 'Action.php', 'code/settings.php', 'code/settings.css', 'code/settings.js', 'code/disable.php',
        'code/captcha/Action.php', 'code/captcha/ActionRoutes.php', 'code/captcha/Module.php', 'code/captcha/Challenge.php',
        'code/captcha/SvgImage.php', 'code/captcha/login.css', 'code/captcha/login.js',
        'code/toolbar/Module.php', 'code/toolbar/toolbar.css', 'code/toolbar/toolbar.js',
        'code/update.php', 'code/update-admin.php', 'code/update-admin.js'
    ] as $relative) {
        $file = $root . '/' . $relative;
        if (is_link($file) || !is_file($file) || !is_readable($file) || filesize($file) === 0) {
            throw new RuntimeException('发布包缺少插件模板或已构建的前端资源。');
        }
    }
    $info = \Typecho\Plugin::parseInfo($root . '/Plugin.php');
    if ($info['title'] !== 'TypechoPro' || pluginUpdateVersion($info['version']) !== $version
        || !$info['activate'] || !$info['deactivate'] || !$info['config']) {
        throw new RuntimeException('发布包插件名称或版本与 GitHub 发行版不一致。');
    }
}

function pluginUpdateSwap(string $root, string $staged, string $backup, string $version): void
{
    pluginUpdateValidate($staged, $version);
    if (file_exists($backup) || is_link($backup)) throw new RuntimeException('备份目录已存在，未安装更新。');
    $settled = false;
    // Catch a PHP shutdown between the two renames. Never replace an existing live directory here.
    register_shutdown_function(static function () use ($root, $backup, &$settled): void {
        if ($settled) return;
        clearstatcache(true);
        if (!file_exists($root) && !is_link($root) && is_dir($backup) && !@rename($backup, $root)) {
            error_log('TypechoPro update shutdown recovery failed. Original directory: ' . $backup);
        }
    });
    if (!@rename($root, $backup)) {
        $settled = true;
        throw new RuntimeException('无法备份当前插件目录，未安装更新。');
    }
    try {
        if (!@rename($staged, $root)) throw new RuntimeException('无法安装新版插件，已恢复原版本。');
        clearstatcache(true);
        pluginUpdateValidate($root, $version);
        $settled = true;
    } catch (Throwable $error) {
        clearstatcache(true);
        if ((is_dir($root) && !@rename($root, $staged)) || !@rename($backup, $root)) {
            error_log('TypechoPro update rollback failed. Original plugin backup: ' . $backup);
            throw new RuntimeException('更新失败且未能自动回滚，请根据服务器日志手动恢复插件目录。', 0, $error);
        }
        $settled = true;
        throw new RuntimeException('更新未通过安装复核，已恢复原版本。', 0, $error);
    }

    if (function_exists('opcache_invalidate')) {
        try {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') @opcache_invalidate($file->getPathname(), true);
            }
        } catch (Throwable $error) {
            error_log('TypechoPro update OPcache invalidation failed: ' . $error->getMessage());
        }
    }
}

function pluginUpdateRemoveJob(string $path): void
{
    if (is_link($path) || !is_dir($path)) {
        @unlink($path);
        return;
    }
    foreach (new FilesystemIterator($path) as $child) pluginUpdateRemoveJob($child->getPathname());
    @rmdir($path);
}

function pluginUpdateInstall(string $root, array $release, ?callable $fetch = null): void
{
    $version = $release['version'];
    if (pluginUpdateVersion($release['tag']) !== $version || !preg_match('/\A[a-f0-9]{64}\z/', $release['digest'] ?? '')) {
        throw new RuntimeException('正式发行版版本或 SHA-256 无效。');
    }
    $fetch = $fetch ?? __NAMESPACE__ . '\\pluginUpdateFetch';
    $reason = pluginUpdateBlockReason($root);
    if ($reason !== null) throw new RuntimeException($reason);
    $root = realpath($root);
    $work = pluginUpdateWorkspace($root);
    $lock = @fopen(pluginUpdateLockPath($work), 'c');
    if ($lock === false) throw new RuntimeException('无法创建插件更新锁。');
    $job = null;
    // Closing the settings page must not interrupt the server while it is switching directories.
    $previousAbort = ignore_user_abort(true);

    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('已有插件更新正在运行，请稍后重试。');
        $current = pluginUpdateLocalVersion($root);
        if ($current === null || !version_compare($version, $current, '>')) {
            throw new RuntimeException('当前版本无法识别或已不低于目标版本，请重新检查。');
        }

        $suffix = bin2hex(random_bytes(8));
        $candidate = $work . '/job-' . $suffix;
        if (!@mkdir($candidate, 0700)) throw new RuntimeException('无法创建私有更新暂存目录。');
        $job = $candidate;
        $zip = $job . '/release.zip';
        $output = @fopen($zip, 'xb');
        if ($output === false) throw new RuntimeException('无法写入插件发布包。');
        try {
            $url = 'https://github.com/' . PLUGIN_UPDATE_REPOSITORY . '/releases/download/' . $release['tag']
                . '/TypechoPro-' . $version . '.zip';
            $fetch($url, $output, PLUGIN_UPDATE_MAX_ZIP);
        } finally {
            fclose($output);
        }
        $actual = hash_file('sha256', $zip);
        if ($actual === false || !hash_equals($release['digest'], $actual)) {
            throw new RuntimeException('发布包 SHA-256 校验失败，未改动插件目录。');
        }

        pluginUpdateExtract($zip, $job);
        $reason = pluginUpdateBlockReason($root);
        if ($reason !== null) throw new RuntimeException($reason);
        if (pluginUpdateLocalVersion($root) !== $current) {
            throw new RuntimeException('插件版本在下载期间发生变化，未安装更新。');
        }
        pluginUpdateSwap($root, $job . '/TypechoPro', $work . '/backup-' . $current . '-'
            . gmdate('Ymd-His') . '-' . $suffix, $version);
    } finally {
        try {
            if ($job !== null) pluginUpdateRemoveJob($job);
        } catch (Throwable $error) {
            error_log('TypechoPro update temporary cleanup failed: ' . $error->getMessage());
        } finally {
            fclose($lock);
            ignore_user_abort((bool) $previousAbort);
        }
    }
}
