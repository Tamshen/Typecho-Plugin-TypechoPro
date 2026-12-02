<?php
namespace TypechoPlugin\TypechoPro;

use Typecho\Router;
use TypechoPlugin\TypechoPro\Captcha\{ActionRoutes, Challenge, Module, SvgImage};
use Widget\Login;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

require_once __DIR__ . '/ActionRoutes.php';
require_once __DIR__ . '/Module.php';
require_once __DIR__ . '/SvgImage.php';

final class Action extends \Typecho\Widget implements \Widget\ActionInterface
{
    public function action()
    {
        // Typecho 1.3 不把外层 Action 的路径参数传给插件 Widget；只从已匹配的 URL 取路由名。
        $route = Router::get(Router::$current ?? '');
        $index = array_search('action', $route['params'] ?? array(), true);
        $action = null;
        if ($index !== false && preg_match($route['regx'], $this->request->getPathInfo() ?? '/', $matches) === 1) {
            $action = $matches[$index + 1] ?? null;
        }
        if ($action === ActionRoutes::LOGIN) {
            $this->pluginLogin();
        } elseif ($action === ActionRoutes::CAPTCHA) {
            $this->pluginRenderCaptcha();
        } else {
            $this->response->setStatus(404)->throwContent('Not Found', 'text/plain');
        }
    }

    private function pluginLogin(): void
    {
        $this->response->setHeader('Cache-Control', 'private, no-store');
        if (!$this->request->isPost()) {
            $this->response->setStatus(405)->setHeader('Allow', 'POST')->throwContent('Method not allowed', 'text/plain');
        }
        // 先保留原生 CSRF 校验，避免跨站请求消费合法验证码。
        Security::alloc()->protect();
        if (!User::alloc()->hasLogin() && Module::pluginSettings()['login'] && !Module::pluginVerify('login')) {
            $name = $this->request->get('name');
            if (is_string($name)) \Typecho\Cookie::set('__typecho_remember_name', $name);
            \Widget\Notice::alloc()->set('验证码错误或已过期，请刷新后重试。', 'error');
            $url = Options::alloc()->adminUrl('login.php', true);
            $referer = $this->request->get('referer');
            if (is_string($referer) && $referer !== '') $url .= '?referer=' . rawurlencode($referer);
            $this->response->redirect($url);
        }
        // 不接管密码验证、记住登录或权限判断，全部交给 Typecho 原生流程。
        Login::alloc()->action();
    }

    private function pluginRenderCaptcha(): void
    {
        $this->response->setHeader('Cache-Control', 'private, no-store');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');
        $this->response->setHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        if (!$this->request->isGet()) {
            $this->response->setStatus(405)->setHeader('Allow', 'GET')->throwContent('Method not allowed', 'text/plain');
        }
        $id = $this->request->get('plugin_captcha_id');
        if (!Challenge::pluginValidId($id) || $this->request->getHeader('Sec-Fetch-Site') === 'cross-site') {
            $this->response->setStatus(400)->throwContent('Invalid challenge request', 'text/plain');
        }
        try {
            $options = Options::alloc();
            Challenge::pluginStart(strpos((string) $options->rootUrl, 'https://') === 0);
            $previous = $this->request->get('plugin_captcha_previous');
            $settings = Module::pluginSettings();
            $scene = $this->request->get('plugin_captcha_scene', 'login');
            if (!is_string($scene) || !in_array($scene, array('login', 'comment'), true) || !$settings[$scene]) {
                session_write_close();
                $this->response->setStatus(403)->throwContent('Captcha scene disabled', 'text/plain');
            }
            $challenge = Challenge::pluginIssue($id, (string) $options->secret, Challenge::pluginValidId($previous) ? $previous : null,
                $settings['length'], $settings['math'], $settings['code'], $scene);
            session_write_close();
            if ($challenge === null) {
                $this->response->setStatus(429)->setHeader('Retry-After', '1')->throwContent('Please wait and refresh', 'text/plain');
            }
            $animated = $this->request->get('plugin_captcha_motion') !== '0';
            $svg = SvgImage::pluginRender($challenge['display'], $animated);
        } catch (\Throwable $error) {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $this->response->setStatus(503)->throwContent('Captcha temporarily unavailable', 'text/plain');
        }
        $this->response->throwContent($svg, 'image/svg+xml');
    }
}
