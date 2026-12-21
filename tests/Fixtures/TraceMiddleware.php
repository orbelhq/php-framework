<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Adds its name to the `X-Trace` header of the response, so a test sees the order of the middlewares.
 */
final readonly class TraceMiddleware implements MiddlewareInterface
{
    public function __construct(private string $name) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withAddedHeader('X-Trace', $this->name);
    }
}
