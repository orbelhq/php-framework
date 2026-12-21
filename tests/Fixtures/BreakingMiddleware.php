<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * A global middleware with a bug: it throws an error that is not an HTTP one.
 */
final readonly class BreakingMiddleware implements MiddlewareInterface
{
    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        throw new RuntimeException('The middleware broke.');
    }
}
