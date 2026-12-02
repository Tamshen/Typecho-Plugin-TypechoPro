<?php
namespace TypechoPlugin\TypechoPro\Captcha;

if (!defined('__TYPECHO_ROOT_DIR__')) exit;

final class Challenge
{
    public const SESSION_KEY = 'plugin_typecho_pro_captcha';
    public const LIFETIME = 300;
    public const ALPHABET = '23456789ACDEFGHJKMNPQRTUVWXY';

    public static function pluginStart(bool $secure = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (headers_sent() || !@session_start(array(
            'use_strict_mode' => 1,
            'cookie_httponly' => true,
            'cookie_secure' => $secure,
            'cookie_samesite' => 'Lax',
            'cookie_path' => '/',
            'cookie_lifetime' => 0,
        ))) {
            throw new \RuntimeException('Session unavailable');
        }
    }

    public static function pluginValidId($id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) === 1;
    }

    // 仅向服务端绘图器返回题面与类型，Session 不保存明文题面或答案。
    public static function pluginIssue(string $id, string $secret, ?string $previous = null, int $length = 4, bool $math = false, bool $code = true, string $scene = 'login'): ?array
    {
        if (!in_array($length, array(4, 5, 6), true) || (!$math && !$code)
            || !in_array($scene, array('login', 'comment'), true)) {
            throw new \InvalidArgumentException('Unsupported CAPTCHA settings');
        }
        $now = time();
        $state = $_SESSION[self::SESSION_KEY] ?? array();
        $state['challenges'] = $state['challenges'] ?? array();
        if (($state['lastIssued'] ?? 0) >= $now) return null;
        foreach ($state['challenges'] as $key => $record) {
            if ($record['expires'] <= $now || $key === $previous) unset($state['challenges'][$key]);
        }
        while (count($state['challenges']) >= 5) array_shift($state['challenges']);
        $kind = $math && (!$code || random_int(0, 2) === 0) ? 'math' : 'code';
        if ($kind === 'math') {
            $left = random_int(2, 9);
            $right = random_int(2, 9);
            $operator = random_int(0, 1) === 0 ? '+' : '-';
            if ($operator === '-' && $left < $right) list($left, $right) = array($right, $left);
            $display = $left . $operator . $right . '=?';
            $answer = (string) ($operator === '+' ? $left + $right : $left - $right);
        } else {
            // 保证至少一个数字和一个字母；展示随机大小写，校验统一大写。
            $letters = 'ACDEFGHJKMNPQRTUVWXY';
            $display = (string) random_int(2, 9) . $letters[random_int(0, strlen($letters) - 1)];
            for ($i = 2; $i < $length; $i++) $display .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            for ($i = $length - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                $swap = $display[$i];
                $display[$i] = $display[$j];
                $display[$j] = $swap;
            }
            $answer = $display;
            for ($i = 0; $i < $length; $i++) {
                if (random_int(0, 1) === 1) $display[$i] = strtolower($display[$i]);
            }
        }
        $state['challenges'][$id] = array(
            'hash' => hash_hmac('sha256', $id . ':' . $answer, $secret),
            'kind' => $kind,
            'length' => $length,
            'scene' => $scene,
            'expires' => $now + self::LIFETIME,
        );
        $state['lastIssued'] = $now;
        $_SESSION[self::SESSION_KEY] = $state;
        return array('display' => $display, 'kind' => $kind);
    }

    public static function pluginVerify($id, $answer, string $secret, string $scene = 'login'): bool
    {
        if (!self::pluginValidId($id)) return false;
        $record = $_SESSION[self::SESSION_KEY]['challenges'][$id] ?? null;
        // 每次尝试都消费验证码，包括格式错误、错误答案与过期答案。
        unset($_SESSION[self::SESSION_KEY]['challenges'][$id]);
        if (!is_array($record) || $record['expires'] <= time() || !is_string($answer)
            || ($record['scene'] ?? 'login') !== $scene) return false;
        $answer = strtoupper(trim($answer));
        if (($record['kind'] ?? 'code') === 'math') {
            if (preg_match('/^[0-9]{1,2}$/D', $answer) !== 1) return false;
            $answer = (string) (int) $answer;
        } else {
            // 以派发时保存的长度校验，设置变更不会使已派发验证码立即失效。
            $length = $record['length'] ?? 6;
            if (!in_array($length, array(4, 5, 6), true)
                || preg_match('/^[' . self::ALPHABET . ']{' . $length . '}$/D', $answer) !== 1) return false;
        }
        return hash_equals($record['hash'], hash_hmac('sha256', $id . ':' . $answer, $secret));
    }
}
