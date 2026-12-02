<?php
namespace TypechoPlugin\TypechoPro\Captcha;

use TypechoPlugin\TypechoPro\Action;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class ActionRoutes
{
    public const LOGIN = 'login';
    public const CAPTCHA = 'plugin-typecho-pro-captcha';
    public const HANDLER = Action::class;

    public static function pluginClaim(array $actions, bool $enabled, bool $login): ?array
    {
        foreach ([self::CAPTCHA => $enabled, self::LOGIN => $enabled && $login] as $route => $needed) {
            if (!$needed) continue;
            if (isset($actions[$route]) && $actions[$route] !== self::HANDLER) return null;
            $actions[$route] = self::HANDLER;
        }
        return $actions;
    }

    public static function pluginRelease(array $actions, bool $enabled = false, bool $login = false): array
    {
        foreach ([self::CAPTCHA => $enabled, self::LOGIN => $enabled && $login] as $route => $needed) {
            if (!$needed && ($actions[$route] ?? null) === self::HANDLER) unset($actions[$route]);
        }
        return $actions;
    }
}
