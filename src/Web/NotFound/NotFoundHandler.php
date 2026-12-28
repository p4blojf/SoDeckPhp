<?php

declare(strict_types=1);

namespace App\Web\NotFound;

use App\Locale;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Http\Status;

final readonly class NotFoundHandler implements RequestHandlerInterface
{
    public function __construct(
        private ResponseFactoryInterface $responses,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $translator = Locale::forRequest($request);
        $response = $this->responses->createResponse(Status::NOT_FOUND)
            ->withHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->withHeader('Content-Language', $translator->getLocale())
            ->withHeader('Vary', 'Accept-Language');
        $response->getBody()->write($translator->translate('Página no encontrada.'));

        return $response;
    }
}
