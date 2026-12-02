<?php
namespace TypechoPlugin\TypechoPro\Captcha;

use Typecho\Common;
use TypechoPlugin\TypechoPro\Plugin;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/ActionRoutes.php';
require_once __DIR__ . '/Challenge.php';

final class Module
{
    public static function pluginSettings(): array
    {
        $options = Plugin::pluginSettings();
        $types = $options['plugin_captcha_types'];
        $scenes = $options['plugin_captcha_scenes'];
        $actions = Options::alloc()->actionTable;
        $enabled = $options['plugin_captcha'] === '1' && ($actions[ActionRoutes::CAPTCHA] ?? null) === ActionRoutes::HANDLER;
        return [
            'length' => (int) $options['plugin_captcha_length'],
            'code' => in_array('code', $types, true),
            'math' => in_array('math', $types, true),
            'login' => $enabled && ($actions[ActionRoutes::LOGIN] ?? null) === ActionRoutes::HANDLER && in_array('login', $scenes, true),
            'comment' => $enabled && in_array('comment', $scenes, true),
        ];
    }

    private static function pluginIsLogin(): bool
    {
        return defined('__TYPECHO_ADMIN__') && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'login.php';
    }

    private static function pluginAsset(string $file): string
    {
        return Plugin::pluginAsset('captcha/' . $file);
    }

    public static function pluginHeader(string $header): string
    {
        if (!self::pluginIsLogin() || !self::pluginSettings()['login']) return $header;
        header('Cache-Control: private, no-store');
        return $header . '<link rel="stylesheet" href="' . self::pluginAsset('login.css') . '">';
    }

    public static function pluginFooter(): void
    {
        if (self::pluginIsLogin() && self::pluginSettings()['login']) self::pluginField('login');
    }

    public static function pluginCommentHeader(string $header, \Widget\Archive $archive): void
    {
        if ($archive->is('single') && $archive->allow('comment') && self::pluginSettings()['comment']) {
            echo '<link rel="stylesheet" href="' . self::pluginAsset('login.css') . '">';
        }
    }

    public static function pluginCommentFooter(\Widget\Archive $archive): void
    {
        if ($archive->is('single') && $archive->allow('comment') && self::pluginSettings()['comment']) self::pluginField('comment');
    }

    public static function pluginVerify(string $scene): bool
    {
        try {
            Challenge::pluginStart(strpos((string) Options::alloc()->rootUrl, 'https://') === 0);
            $request = \Typecho\Request::getInstance();
            $valid = Challenge::pluginVerify($request->get('plugin_captcha_id'), $request->get('plugin_captcha_answer'),
                (string) Options::alloc()->secret, $scene);
            session_write_close();
            return $valid;
        } catch (\Throwable $error) {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            return false;
        }
    }

    public static function pluginVerifyComment(array $comment, \Widget\Archive $archive): array
    {
        if (self::pluginSettings()['comment'] && !self::pluginVerify('comment')) {
            $message = '验证码错误或已过期，请点击图片刷新后重试。';
            $request = \Typecho\Request::getInstance();
            if (strtolower((string) $request->getHeader('X-Requested-With')) === 'xmlhttprequest') {
                $response = new \Typecho\Widget\Response($request, \Typecho\Response::getInstance());
                $response->setStatus(403)->setHeader('Cache-Control', 'private, no-store')->throwContent(
                    '<!doctype html><html lang="zh-CN"><meta charset="utf-8"><title>验证码验证失败</title><main><h1>'
                    . $message . '</h1></main></html>');
            }
            throw new \Typecho\Widget\Exception($message, 403);
        }
        return $comment;
    }

    private static function pluginField(string $scene): void
    {
        $settings = self::pluginSettings();
        $options = Options::alloc();
        $url = \Typecho\Router::url('do', array('action' => ActionRoutes::CAPTCHA, 'widget' => 'Action'),
            Common::url('index.php', $options->rootUrl));
        $id = bin2hex(random_bytes(16));
        $control = 'plugin-captcha-' . $scene;
        $minimum = $settings['math'] ? 1 : $settings['length'];
        $maximum = $settings['code'] ? $settings['length'] : 2;
        ?>
        <div class="plugin-svg-captcha" data-plugin-svg-captcha data-image-url="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>"
            data-scene="<?php echo $scene; ?>" data-code-length="<?php echo $settings['length']; ?>"
            data-code-enabled="<?php echo $settings['code'] ? '1' : '0'; ?>" data-math-enabled="<?php echo $settings['math'] ? '1' : '0'; ?>" hidden>
            <label for="<?php echo $control; ?>-answer" class="sr-only">验证码字符或算式计算结果</label>
            <input type="hidden" name="plugin_captcha_id" value="<?php echo $id; ?>">
            <div class="plugin-svg-captcha-row">
                <input class="text-l w-100" type="text" id="<?php echo $control; ?>-answer" name="plugin_captcha_answer"
                    placeholder="<?php echo !$settings['code'] ? '计算结果' : ($settings['math'] ? '字符或结果' : $settings['length'] . '位验证码'); ?>"
                    inputmode="<?php echo $settings['code'] ? 'text' : 'numeric'; ?>"
                    autocomplete="<?php echo $scene === 'login' ? 'one-time-code' : 'off'; ?>" autocapitalize="off" spellcheck="false"
                    pattern="[A-Za-z0-9]{<?php echo $minimum === $maximum ? $minimum : $minimum . ',' . $maximum; ?>}"
                    minlength="<?php echo $minimum; ?>" maxlength="<?php echo $maximum; ?>" required aria-describedby="<?php echo $control; ?>-status">
                <button type="button" class="plugin-svg-captcha-refresh" aria-label="刷新验证码" title="点击更换验证码">
                    <img width="160" height="47" alt="验证码" draggable="false">
                    <span class="plugin-svg-captcha-placeholder" data-captcha-placeholder aria-hidden="true">加载中…</span>
                </button>
            </div>
            <p id="<?php echo $control; ?>-status" class="plugin-svg-captcha-status" role="status" aria-live="polite" hidden></p>
        </div>
        <noscript><p class="plugin-svg-captcha-noscript">请启用 JavaScript，以加载本地验证码。</p></noscript>
        <script src="<?php echo self::pluginAsset('login.js'); ?>" defer></script>
        <?php
    }
}
