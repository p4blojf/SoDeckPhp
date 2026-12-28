<?php

declare(strict_types=1);

namespace App;

use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Translator\CategorySource;
use Yiisoft\Translator\Message\Php\MessageSource;
use Yiisoft\Translator\SimpleMessageFormatter;
use Yiisoft\Translator\Translator;

final class Locale
{
    public static function forRequest(ServerRequestInterface $request): Translator
    {
        return (new Translator(
            locale: self::detect($request->getHeaderLine('Accept-Language')),
            defaultCategory: 'sodeckphp',
            defaultMessageFormatter: new SimpleMessageFormatter(),
        ))->addCategorySources(new CategorySource('sodeckphp', new MessageSource(dirname(__DIR__) . '/messages')));
    }

    private static function detect(string $header): string
    {
        $language = 'es';
        $best = 0.0;
        foreach (explode(',', $header) as $entry) {
            if (!preg_match('/^\s*(en|es)(?:-[a-z0-9]{1,8})*\s*(?:;\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/i', $entry, $matches)) {
                continue;
            }
            $quality = (float) ($matches[2] ?? 1);
            if ($quality > $best) {
                $language = strtolower($matches[1]);
                $best = $quality;
            }
        }

        return $language;
    }

    public static function error(Translator $translator, string $message): string
    {
        if (preg_match('/^(Sonos rechazó (?:la solicitud|el intercambio OAuth) \(HTTP )(\d+)(\)\.)$/u', $message, $parts)) {
            return $translator->translate($parts[1] . '{status}' . $parts[3], ['status' => $parts[2]]);
        }
        return $translator->translate($message);
    }
}
