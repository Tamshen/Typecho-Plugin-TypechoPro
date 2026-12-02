<?php
namespace TypechoPlugin\TypechoPro;

use RuntimeException;
use Throwable;
use Typecho\Request;
use Typecho\Response;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Layout;
use Typecho\Widget\Response as WidgetResponse;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/update.php';

function pluginUpdateTarget(): string
{
    return __TYPECHO_ROOT_DIR__ . __TYPECHO_PLUGIN_DIR__ . '/TypechoPro';
}

function pluginUpdateKey(): string
{
    $user = User::alloc();
    return hash_hmac('sha256', 'TypechoPro:plugin_update_release:' . $user->uid . ':' . $user->authCode, (string) Options::alloc()->secret);
}

function pluginUpdatePanel(Form $form, string $scriptUrl): void
{
    $root = pluginUpdateTarget();
    $endpoint = Security::alloc()->getIndex('/action/plugins-edit?config=TypechoPro');
    $current = pluginUpdateLocalVersion($root) ?? '无法识别';
    $blocked = pluginUpdateBlockReason($root);
    $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $panel = new Layout('ul', ['class' => 'typecho-option', 'data-typecho-pro-update-panel' => '']);
    $panel->html('<li data-plugin-update="' . $escape($endpoint) . '">'
        . '<strong class="typecho-label">插件在线更新</strong>'
        . '<p>当前版本：<span data-plugin-update-current>' . $escape($current) . '</span></p>'
        . ($blocked === null ? '' : '<p>' . $escape($blocked) . '</p>')
        . '<p><button type="button" class="btn" data-plugin-update-check disabled>检查更新</button> '
        . '<a href="https://github.com/' . PLUGIN_UPDATE_REPOSITORY . '/releases" rel="noreferrer">查看发行说明</a></p>'
        . '<p data-plugin-update-status role="status" aria-atomic="true"></p>'
        . '<div data-plugin-update-confirm hidden><p>安装会替换整个插件目录，备份旧文件，不改动数据库里的插件设置。</p>'
        . '<p><button type="button" class="btn primary" data-plugin-update-install>确认安装</button></p></div>'
        . '<noscript><p>在线更新需要 JavaScript，也可以从发行页下载安装包手动更新。</p></noscript>'
        . '<script src="' . $scriptUrl . '" defer></script></li>');
    $form->addItem($panel);
}

function pluginUpdateHandle(string $operation): void
{
    $request = Request::getInstance();
    $response = new WidgetResponse($request, Response::getInstance());
    $response->setHeader('Cache-Control', 'private, no-store');
    $response->setHeader('X-Content-Type-Options', 'nosniff');
    // Typecho 的 plugins-edit 入口先做管理员校验及 CSRF 校验，这里也显式检查。
    if (!$request->isPost()) $response->setStatus(405)->setHeader('Allow', 'POST')->throwJson(['error' => '更新操作仅接受 POST。']);
    if (!User::alloc()->pass('administrator', true)) $response->setStatus(403)->throwJson(['error' => '需要管理员权限。']);
    Security::alloc()->protect();

    try {
        $root = pluginUpdateTarget();
        if ($operation === 'check') {
            $current = pluginUpdateLocalVersion($root);
            if ($current === null) throw new RuntimeException('无法识别已安装的插件版本，请手动更新。');
            $release = pluginUpdateLatest();
            $available = version_compare($release['version'], $current, '>');
            $blocked = pluginUpdateBlockReason($root);
            if ($available && $blocked === null && $release['digest'] === null) {
                $blocked = '该发行版没有 update.json 校验清单，请前往发行页手动下载安装包。';
            }
            $result = ['current' => $current, 'latest' => $release['version'], 'available' => $available, 'blocked' => $blocked,
                'ticket' => $available && $blocked === null ? pluginUpdateIssueTicket($release, pluginUpdateKey()) : null];
        } elseif ($operation === 'install') {
            $ticket = $_POST['plugin_update_ticket'] ?? null;
            $release = is_string($ticket) ? pluginUpdateReadTicket($ticket, pluginUpdateKey()) : null;
            if ($release === null) throw new RuntimeException('更新确认已过期或无效，请重新检查更新。');
            pluginUpdateInstall($root, $release);
            $result = ['current' => $release['version']];
        } else {
            $response->setStatus(400)->throwJson(['error' => '未知的更新操作。']);
            return;
        }
    } catch (RuntimeException $error) {
        $response->setStatus(400)->throwJson(['error' => $error->getMessage()]);
        return;
    } catch (Throwable $error) {
        error_log('TypechoPro update: ' . $error->getMessage());
        $response->setStatus(500)->throwJson(['error' => '更新操作失败，请查看服务器日志。']);
        return;
    }
    $response->throwJson($result);
}
