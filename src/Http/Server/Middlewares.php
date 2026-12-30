<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\Http\Message\OutgoingResponse;

/** @internal */
final readonly class Middlewares
{
    /** @param list<Middleware> $middlewares the first one is the first to see the request */
    private function __construct(private array $middlewares) {}

    /**
     * @param list<class-string> $names
     * @param Closure(class-string): object $build
     */
    public static function of(array $names, Closure $build): self
    {
        return new self(array_map(static function (string $name) use ($build): Middleware {
            $middleware = $build($name);

            return $middleware instanceof Middleware
                ? $middleware
                : throw new LogicException("{$name} is not a middleware. Write: implements Middleware (E20).");
        }, $names));
    }

    /** @param Closure(): OutgoingResponse $inside */
    public function around(IncomingRequest $request, Closure $inside): OutgoingResponse
    {
        foreach (array_reverse($this->middlewares) as $middleware) {
            $inside = static fn(): OutgoingResponse => Next::around($middleware, $request, $inside);
        }

        return $inside();
    }
}
