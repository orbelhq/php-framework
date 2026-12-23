<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Container\Container;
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
     * The middlewares, those named by their class built by the container, around a handler.
     *
     * @param list<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     */
    public static function of(Container $container, array $middlewares, RequestHandlerInterface $handler): self
    {
        $built = [];

        foreach ($middlewares as $middleware) {
            $built[] = $middleware instanceof MiddlewareInterface ? $middleware : $container->make($middleware);
        }

        return new self($built, $handler);
    }

    /**
     * @param list<MiddlewareInterface> $middleware
     */
    private function __construct(private array $middleware, private RequestHandlerInterface $handler) {}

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
