<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

use Orbel\Foundation\Application;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A middleware that names the API, as 3.x allowed.
 */
final readonly class ApiGuard implements MiddlewareInterface
{
    public function __construct(private Application $app) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request->withAttribute('debug', $this->app->isDebug));
    }
}
