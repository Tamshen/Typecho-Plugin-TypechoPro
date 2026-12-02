<?php
namespace TypechoPlugin\TypechoPro;

use Typecho\Common;
use Typecho\Plugin\PluginInterface;
use Typecho\Request;
use Typecho\Response;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Response as WidgetResponse;
use Utils\Helper;
use Widget\Notice;
use Widget\Options;
use Widget\Plugins\Edit;
use TypechoPlugin\TypechoPro\Captcha\{ActionRoutes, Challenge, Module as Captcha};
use TypechoPlugin\TypechoPro\Toolbar\Module as Toolbar;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/code/toolbar/Module.php';
require_once __DIR__ . '/code/captcha/Module.php';
require_once __DIR__ . '/code/settings.php';

/**
 * 可独立启停的 Typecho 增强功能：前台编辑工具栏与 SVG 验证码。
 *
 * @package TypechoPro
 * @author Dalton
 * @version 1.0.0
 * @link https://github.com/Tamshen/Typecho-Plugin-TypechoPro
 * @since 1.3.0
 */
final class Plugin implements PluginInterface
{
    private const VERSION = '1.0.0';

    public static function activate()
    {
        $archive = \Typecho\Plugin::factory('Widget\\Archive');
        $archive->beforeRender = [self::class, 'pluginToolbarBeforeRender'];
        $archive->header = [self::class, 'pluginArchiveHeader'];
        $archive->footer = [self::class, 'pluginArchiveFooter'];
        \Typecho\Plugin::factory('admin/header.php')->header = [self::class, 'pluginLoginHeader'];
        \Typecho\Plugin::factory('admin/footer.php')->begin = [self::class, 'pluginLoginFooter'];
        \Typecho\Plugin::factory('Widget\\Feedback')->comment = [self::class, 'pluginVerifyComment'];
        return _t('TypechoPro 已启用，请到「设置」选择需要的模块。');
    }

    public static function deactivate()
    {
        $actions = Options::alloc()->actionTable;
        $released = ActionRoutes::pluginRelease($actions);
        if ($released !== $actions) Helper::setOption('actionTable', $released);
    }

    public static function config(Form $form)
    {
        $request = Request::getInstance();
        if ($request->isPost() && rtrim($request->getPathInfo() ?? '', '/') === '/action/plugins-edit'
            && array_key_exists('plugin_update_action', $_POST)) {
            require_once __DIR__ . '/code/update-admin.php';
            $operation = $_POST['plugin_update_action'];
            pluginUpdateHandle(is_string($operation) ? $operation : '');
            return;
        }
        pluginSettingsForm($form, defined('__TYPECHO_ADMIN__') && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'options-plugin.php');
    }

    public static function personalConfig(Form $form) {}

    // Typecho autoloads this public entry before dispatching registered callbacks.
    public static function pluginToolbarBeforeRender(\Widget\Archive $archive): void
    {
        Toolbar::pluginBeforeRender($archive);
    }

    public static function pluginArchiveHeader(string $header, \Widget\Archive $archive): void
    {
        Toolbar::pluginHeader($header, $archive);
        Captcha::pluginCommentHeader($header, $archive);
    }

    public static function pluginArchiveFooter(\Widget\Archive $archive): void
    {
        Toolbar::pluginFooter($archive);
        Captcha::pluginCommentFooter($archive);
    }

    public static function pluginLoginHeader(string $header): string
    {
        return Captcha::pluginHeader($header);
    }

    public static function pluginLoginFooter(): void
    {
        Captcha::pluginFooter();
    }

    public static function pluginVerifyComment(array $comment, \Widget\Archive $archive): array
    {
        return Captcha::pluginVerifyComment($comment, $archive);
    }

    public static function pluginNormalize(array $raw): array
    {
        $choices = static function ($selected, array $allowed): array {
            if (!is_array($selected)) return [];
            return array_values(array_filter($allowed, static fn ($choice) => in_array($choice, $selected, true)));
        };
        $length = $raw['plugin_captcha_length'] ?? '4';
        return [
            'plugin_toolbar' => ($raw['plugin_toolbar'] ?? null) === '1' ? '1' : '0',
            'plugin_captcha' => ($raw['plugin_captcha'] ?? null) === '1' ? '1' : '0',
            'plugin_captcha_scenes' => $choices($raw['plugin_captcha_scenes'] ?? ['login'], ['login', 'comment']),
            'plugin_captcha_types' => $choices($raw['plugin_captcha_types'] ?? ['code'], ['code', 'math']),
            'plugin_captcha_length' => in_array($length, ['4', '5', '6'], true) ? $length : '4',
        ];
    }

    public static function pluginSettings(): array
    {
        try {
            return self::pluginNormalize(Options::alloc()->plugin('TypechoPro')->toArray());
        } catch (\Typecho\Plugin\Exception $error) {
            return self::pluginNormalize([]);
        }
    }

    public static function pluginAsset(string $file): string
    {
        return htmlspecialchars(Common::url('TypechoPro/code/' . $file, Options::alloc()->pluginUrl)
            . '?v=' . self::VERSION, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function configHandle(array $settings, bool $isInit): void
    {
        if (!$isInit) {
            if (!Request::getInstance()->isPost()) self::pluginReturn('设置只能通过表单保存。', 'error');
            $settings['plugin_captcha_scenes'] ??= [];
            $settings['plugin_captcha_types'] ??= [];
        }
        $next = self::pluginNormalize($settings);
        if ($isInit) {
            Edit::configPlugin('TypechoPro', $next);
            return;
        }

        $enabled = $next['plugin_captcha'] === '1';
        $login = in_array('login', $next['plugin_captcha_scenes'], true);
        $actions = Options::alloc()->actionTable;
        $claimed = ActionRoutes::pluginClaim($actions, $enabled, $login);
        if ($enabled && !$next['plugin_captcha_scenes']) self::pluginReturn('开启验证码前，请至少选择一个使用场景。原设置未变更。', 'error');
        if ($enabled && !$next['plugin_captcha_types']) self::pluginReturn('开启验证码前，请至少选择一种题型。原设置未变更。', 'error');
        if ($claimed === null) self::pluginReturn('验证码所需的路由已被其他插件占用。请先解除冲突，原设置未变更。', 'error');
        if ($enabled && !self::pluginSessionReady()) self::pluginReturn('PHP Session 不可写，未启用验证码。请检查服务器配置后再试。', 'error');

        // Claim new routes before making settings effective; release unused routes after saving.
        if ($claimed !== $actions) Helper::setOption('actionTable', $claimed);
        Edit::configPlugin('TypechoPro', $next);
        $released = ActionRoutes::pluginRelease($claimed, $enabled, $login);
        if ($released !== $claimed) Helper::setOption('actionTable', $released);
        self::pluginReturn('设置已保存。', 'success');
    }

    private static function pluginSessionReady(): bool
    {
        if (!function_exists('session_start') || !function_exists('session_write_close')) return false;
        $paths = explode(';', session_save_path());
        if (ini_get('session.save_handler') === 'files' && !is_writable(end($paths) ?: sys_get_temp_dir())) return false;
        $started = session_status() !== PHP_SESSION_ACTIVE;
        try {
            Challenge::pluginStart(str_starts_with((string) Options::alloc()->rootUrl, 'https://'));
            return !$started || session_write_close();
        } catch (\Throwable $error) {
            return false;
        }
    }

    private static function pluginReturn(string $message, string $type): void
    {
        Notice::alloc()->set($message, $type);
        $response = new WidgetResponse(Request::getInstance(), Response::getInstance());
        $response->redirect(Options::alloc()->adminUrl('options-plugin.php?config=TypechoPro', true));
    }
}
