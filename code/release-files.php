<?php
// Packaging-only allowlist for the TypechoPro release ZIP. Not part of the install ZIP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

return [
    'Plugin.php',
    'Action.php',
    'README.md',
    'code/settings.php',
    'code/settings.css',
    'code/settings.js',
    'code/disable.php',
    'code/toolbar/Module.php',
    'code/toolbar/toolbar.css',
    'code/toolbar/toolbar.js',
    'code/captcha/Module.php',
    'code/captcha/Action.php',
    'code/captcha/ActionRoutes.php',
    'code/captcha/Challenge.php',
    'code/captcha/SvgImage.php',
    'code/captcha/login.css',
    'code/captcha/login.js',
    'code/update.php',
    'code/update-admin.php',
    'code/update-admin.js',
];
