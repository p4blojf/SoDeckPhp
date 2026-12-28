<?php

declare(strict_types=1);

use App\Sonos;

$options = [
    'cookie_lifetime' => Sonos::SESSION_LIFETIME,
    'gc_maxlifetime' => Sonos::SESSION_LIFETIME,
    'gc_probability' => 1,
    'gc_divisor' => 100,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
];

if (PHP_SAPI === 'cli-server') {
    $path = dirname(__DIR__, 2) . '/runtime/sessions';
    if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Unable to create the SoDeckPhp session directory.');
    }
    $options['save_path'] = $path;
    $options['name'] = 'SODECKPHPSESSID';
}

return ['yiisoft/session' => ['session' => ['options' => $options]]];
