<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Turns every response into an HTML page that loads scripts of another site, which the emitter refuses to send.
 */
final readonly class ForeignScripts implements MiddlewareInterface
{
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)
            ->withHeader('Content-Type', 'text/html')
            ->withHeader('Content-Security-Policy', 'script-src https://cdn.example.com');
    }
}
