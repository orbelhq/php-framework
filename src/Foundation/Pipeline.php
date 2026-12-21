<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs PSR-15 middleware in order, then the final handler.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Pipeline implements RequestHandlerInterface
{
    /**
     * @param list<MiddlewareInterface> $middleware
     */
    public function __construct(private array $middleware, private RequestHandlerInterface $handler) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $next = $this->middleware[0] ?? null;

        if ($next === null) {
            return $this->handler->handle($request);
        }

        return $next->process($request, new self(array_slice($this->middleware, 1), $this->handler));
    }
}
