<?php
// 独立测试，无需启动 Typecho、GD、数据库或网络。
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('__TYPECHO_ROOT_DIR__', dirname(__DIR__, 2));
require dirname(__DIR__) . '/captcha/ActionRoutes.php';
require dirname(__DIR__) . '/captcha/Challenge.php';
require dirname(__DIR__) . '/captcha/SvgImage.php';

use TypechoPlugin\TypechoPro\Captcha\ActionRoutes;
use TypechoPlugin\TypechoPro\Captcha\Challenge;
use TypechoPlugin\TypechoPro\Captcha\SvgImage;

function pluginAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function pluginIssue(?string $previous = null, int $length = 4, bool $math = false): array
{
    $_SESSION[Challenge::SESSION_KEY]['lastIssued'] = 0;
    $id = bin2hex(random_bytes(16));
    $challenge = Challenge::pluginIssue($id, 'test-secret', $previous, $length, $math);
    $answer = $challenge['display'];
    if ($challenge['kind'] === 'math') {
        pluginAssert(preg_match('/^([2-9])([+-])([2-9])=\?$/D', $answer, $parts) === 1, 'bounded arithmetic display');
        $answer = (string) ($parts[2] === '+' ? (int) $parts[1] + (int) $parts[3] : (int) $parts[1] - (int) $parts[3]);
    }
    return array($id, $answer, $challenge);
}
$_SESSION = array();
list($id, $code, $challenge) = pluginIssue();
pluginAssert($challenge['kind'] === 'code' && strlen($code) === 4, 'default four characters with math off');
pluginAssert(Challenge::pluginVerify($id, $code, 'test-secret'), 'correct answer');
pluginAssert(!Challenge::pluginVerify($id, $code, 'test-secret'), 'single use');
list($id, $code) = pluginIssue();
pluginAssert(!Challenge::pluginVerify($id, '000000', 'test-secret'), 'reject incorrect answer');
pluginAssert(!Challenge::pluginVerify($id, $code, 'test-secret'), 'incorrect attempt consumes challenge');
list($id, $code) = pluginIssue();
pluginAssert(!Challenge::pluginVerify($id, array($code), 'test-secret'), 'reject array input');
pluginAssert(!Challenge::pluginVerify($id, $code, 'test-secret'), 'malformed attempt consumes challenge');
list($id, $code) = pluginIssue();
$_SESSION[Challenge::SESSION_KEY]['challenges'][$id]['expires'] = time() - 1;
pluginAssert(!Challenge::pluginVerify($id, $code, 'test-secret'), 'expiry');
list($id, $code) = pluginIssue();
$state = $_SESSION;
$_SESSION = array();
pluginAssert(!Challenge::pluginVerify($id, $code, 'test-secret'), 'other session rejected');
$_SESSION = $state;
pluginAssert(Challenge::pluginVerify($id, $code, 'test-secret'), 'original session still works');
list($oldId, $oldCode) = pluginIssue();
list($newId, $newCode) = pluginIssue($oldId);
pluginAssert(!Challenge::pluginVerify($oldId, $oldCode, 'test-secret'), 'refresh invalidates old challenge');
pluginAssert(Challenge::pluginVerify($newId, $newCode, 'test-secret'), 'new challenge works');
for ($i = 0; $i < 8; $i++) pluginIssue();
pluginAssert(count($_SESSION[Challenge::SESSION_KEY]['challenges']) === 5, 'bounded multi-tab state');
pluginAssert(Challenge::pluginIssue(bin2hex(random_bytes(16)), 'test-secret') === null, 'issuance throttled');
pluginAssert(!Challenge::pluginValidId(array()) && !Challenge::pluginValidId('../x'), 'invalid identifiers');
$cases = array();
foreach (array(4, 5, 6) as $length) {
    for ($i = 0; $i < 40; $i++) {
        list($id, $answer, $challenge) = pluginIssue(null, $length, false);
        pluginAssert($challenge['kind'] === 'code' && strlen($answer) === $length, 'configured length, math disabled');
        pluginAssert(preg_match('/[A-Za-z]/', $answer) === 1 && preg_match('/[2-9]/', $answer) === 1, 'letters and digits guaranteed');
        if (preg_match('/[a-z]/', $answer)) $cases['lower'] = true;
        if (preg_match('/[A-Z]/', $answer)) $cases['upper'] = true;
        SvgImage::pluginRender($challenge['display']);
        pluginAssert(Challenge::pluginVerify($id, $i % 2 ? strtoupper($answer) : strtolower($answer), 'test-secret'), 'case insensitive input');
    }
}
pluginAssert(isset($cases['lower'], $cases['upper']), 'both display cases generated');
list($id, $answer) = pluginIssue();
pluginAssert(!Challenge::pluginVerify($id, $answer . '2', 'test-secret'), 'wrong length rejected');
list($id, $answer) = pluginIssue(null, 6);
pluginAssert(Challenge::pluginVerify($id, $answer, 'test-secret'), 'issued length remains valid independently of defaults');
$seen = array();
for ($i = 0; $i < 100; $i++) {
    list($id, $answer, $challenge) = pluginIssue(null, 4, true);
    $seen[$challenge['kind']] = true;
    if ($challenge['kind'] === 'code') {
        pluginAssert(preg_match('/^[' . Challenge::ALPHABET . ']{4}$/iD', $answer) === 1, 'allowed alphabet');
        pluginAssert(preg_match('/[A-Z]/i', $answer) === 1 && preg_match('/[2-9]/', $answer) === 1, 'mixed letters and digits');
        pluginAssert(Challenge::pluginVerify($id, strtolower($answer), 'test-secret'), 'case insensitive code');
    } else {
        pluginAssert((int) $answer >= 0 && (int) $answer <= 18, 'arithmetic result bounds');
        pluginAssert(!Challenge::pluginVerify($id, $challenge['display'], 'test-secret'), 'do not accept expression as answer');
    }
    pluginAssert(!array_key_exists('answer', $_SESSION[Challenge::SESSION_KEY]['challenges'][$id] ?? array()), 'no plaintext answer stored');
}
pluginAssert(isset($seen['code'], $seen['math']), 'both kinds generated');
$id = bin2hex(random_bytes(16));
$_SESSION[Challenge::SESSION_KEY]['challenges'][$id] = array('kind' => 'math', 'expires' => time() + 300,
    'hash' => hash_hmac('sha256', $id . ':0', 'test-secret'));
pluginAssert(Challenge::pluginVerify($id, '00', 'test-secret'), 'zero result and numeric normalization');
$id = bin2hex(random_bytes(16));
$_SESSION[Challenge::SESSION_KEY]['challenges'][$id] = array('kind' => 'math', 'expires' => time() + 300,
    'hash' => hash_hmac('sha256', $id . ':18', 'test-secret'));
pluginAssert(Challenge::pluginVerify($id, '18', 'test-secret'), 'two digit math result');
$_SESSION[Challenge::SESSION_KEY]['lastIssued'] = 0;
$id = bin2hex(random_bytes(16));
$onlyMath = Challenge::pluginIssue($id, 'test-secret', null, 4, true, false, 'comment');
pluginAssert($onlyMath['kind'] === 'math', 'math-only selection');
$record = $_SESSION[Challenge::SESSION_KEY]['challenges'][$id];
pluginAssert($record['scene'] === 'comment', 'issued scene is stored');
preg_match('/^([2-9])([+-])([2-9])=\?$/D', $onlyMath['display'], $parts);
$result = (string) ($parts[2] === '+' ? (int) $parts[1] + (int) $parts[3] : (int) $parts[1] - (int) $parts[3]);
pluginAssert(!Challenge::pluginVerify($id, $result, 'test-secret', 'login'), 'cannot reuse comment challenge for login');
$_SESSION[Challenge::SESSION_KEY]['challenges'][$id] = $record;
pluginAssert(Challenge::pluginVerify($id, $result, 'test-secret', 'comment'), 'comment challenge succeeds in comment scene');
$invalidTypes = false;
try { Challenge::pluginIssue(bin2hex(random_bytes(16)), 'test-secret', null, 4, false, false); }
catch (InvalidArgumentException $error) { $invalidTypes = true; }
pluginAssert($invalidTypes, 'at least one type required');
$svg = SvgImage::pluginRender('A2D7Q9');
pluginAssert(strpos($svg, '<svg') !== false && strpos($svg, '<path') !== false, 'SVG paths');
foreach (array('<text', '<script', 'href=', '<foreignObject', 'data-answer') as $forbidden) {
    pluginAssert(stripos($svg, $forbidden) === false, 'no answer text or active/external SVG content');
}
pluginAssert($svg !== SvgImage::pluginRender('A2D7Q9'), 'geometry randomized');
pluginAssert(strpos($svg, '<feTurbulence') !== false && strpos($svg, '<feDisplacementMap') !== false, 'SVG distortion filter');
pluginAssert(substr_count($svg, '<animateTransform') === 3, 'glyph float, glyph sway and foreground interference');
pluginAssert(strpos($svg, 'type="rotate"') !== false, 'glyph sway rotation');
$static = SvgImage::pluginRender('7+8=?', false);
pluginAssert(strpos($static, '<animate') === false && strpos($static, '<filter') !== false, 'reduced-motion keeps static filter only');
foreach (array('123456', '7*8=?', '<script', 'ABO123') as $invalid) {
    $rejected = false;
    try { SvgImage::pluginRender($invalid); } catch (InvalidArgumentException $error) { $rejected = true; }
    pluginAssert($rejected, 'reject unsupported SVG input');
}
$action = \TypechoPlugin\TypechoPro\Action::class;
$other = 'TypechoPlugin\\Other\\Action';
$otherRoutes = ['unrelated' => $other];
$imageOnly = $otherRoutes + [ActionRoutes::CAPTCHA => $action];
$routes = $imageOnly + [ActionRoutes::LOGIN => $action];
pluginAssert(ActionRoutes::pluginClaim($otherRoutes, false, false) === $otherRoutes, 'disabled captcha does not register routes');
pluginAssert(ActionRoutes::pluginClaim($otherRoutes, true, false) === $imageOnly, 'comment mode keeps native login');
pluginAssert(ActionRoutes::pluginClaim($otherRoutes, true, true) === $routes, 'login mode registers both routes');
pluginAssert(ActionRoutes::pluginClaim($routes, true, true) === $routes, 'registration can be rerun');
foreach ([ActionRoutes::LOGIN, ActionRoutes::CAPTCHA] as $name) {
    pluginAssert(ActionRoutes::pluginClaim([$name => $other], true, true) === null, 'refuse a conflicting ' . $name . ' route');
}
pluginAssert(ActionRoutes::pluginRelease($routes, true, false) === $imageOnly, 'turning off login preserves the comment image route');
pluginAssert(ActionRoutes::pluginRelease($routes) === $otherRoutes, 'remove only the plugin’s own routes');
pluginAssert(ActionRoutes::pluginRelease([ActionRoutes::LOGIN => $other, ActionRoutes::CAPTCHA => $action]) ===
    [ActionRoutes::LOGIN => $other], 'leave another plugin’s login route alone');
echo "PASS: challenge lifecycle, scene isolation, SVG rendering, action registration and recovery.\n";
