<?php

declare(strict_types=1);

use Yiisoft\Aliases\Aliases;
use Yiisoft\Assets\AssetBundle;
use Yiisoft\Assets\AssetPublisher;

require dirname(__DIR__) . '/vendor/autoload.php';

$publisher = new AssetPublisher(new Aliases(), forceCopy: true);
$packages = [
    'bootstrap' => ['twbs/bootstrap', ['LICENSE', 'dist/css/bootstrap.min.css', 'dist/css/bootstrap.min.css.map']],
    'fontawesome' => ['fortawesome/font-awesome', [
        'LICENSE.txt', 'css/fontawesome.min.css', 'css/solid.min.css',
        'webfonts/fa-solid-900.woff2', 'webfonts/fa-solid-900.ttf',
    ]],
];

foreach ($packages as $name => [$package, $files]) {
    $bundle = new AssetBundle();
    $bundle->sourcePath = str_replace('\\', '/', dirname(__DIR__)) . '/vendor/' . $package;
    $bundle->basePath = dirname(__DIR__) . '/public/assets';
    $bundle->baseUrl = '/assets';
    $allowed = [$bundle->sourcePath => true];
    foreach ($files as $file) {
        $path = $bundle->sourcePath . '/' . $file;
        if (!is_file($path)) {
            throw new RuntimeException("Missing asset: $path");
        }
        while ($path !== $bundle->sourcePath) {
            $allowed[$path] = true;
            $path = dirname($path);
        }
    }
    $bundle->publishOptions['beforeCopy'] = static fn(string $path): bool =>
        isset($allowed[str_replace('\\', '/', $path)]);
    $publisher->withHashCallback(static fn(): string => $name)->publish($bundle);
}
