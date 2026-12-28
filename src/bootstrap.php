<?php

declare(strict_types=1);

use App\Environment;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$file = $root . '/runtime/sonos.env';
$runtimeSettings = [];
try {
    \Dotenv\Dotenv::createImmutable($root)->safeLoad();
    // Only accept Sonos settings from the writable runtime directory.
    if (is_file($file)) {
        $contents = @file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException();
        }
        $runtimeSettings = \Dotenv\Dotenv::parse($contents);
    }
    foreach ($runtimeSettings as $key => $value) {
        if (in_array($key, App\Sonos::SETTINGS, true)) {
            $_ENV[$key] = $value;
        }
    }
} catch (RuntimeException | \Dotenv\Exception\ExceptionInterface) {
    // Parser exceptions may contain a line with credentials.
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Revisa la sintaxis y los permisos de .env y runtime/sonos.env. Guarda una copia privada antes de retirar un archivo dañado y volver a /setup.');
}

Environment::prepare();

