<?php
// CLI recovery: turn off only the TypechoPro captcha module.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || !is_file($root . '/config.inc.php')) {
    fwrite(STDERR, "Usage: php code/disable.php /absolute/path/to/typecho\n");
    exit(1);
}

require $root . '/config.inc.php';
require_once __DIR__ . '/captcha/ActionRoutes.php';
$options = \Widget\Options::alloc();
if (isset($options->plugins['activated']['TypechoPro'])) {
    \Widget\Plugins\Edit::configPlugin('TypechoPro', ['plugin_captcha' => '0']);
}
$actions = $options->actionTable;
$released = \TypechoPlugin\TypechoPro\Captcha\ActionRoutes::pluginRelease($actions);
if ($released !== $actions) \Utils\Helper::setOption('actionTable', $released);
echo "TypechoPro CAPTCHA disabled. Other modules and unrelated login handlers were not changed.\n";
