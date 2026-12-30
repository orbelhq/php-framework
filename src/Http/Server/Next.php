<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Throwable;

/** What a middleware goes on with: the next middleware, the guards, then the action. */
final class Next
{
    private ?Response $response = null;

    /** @param Closure(): Response $next gives an answer in every case, and never throws */
    private function __construct(private readonly Closure $next) {}

    /** Asked twice, it gives the same answer: the action runs once. */
    public function handle(IncomingRequest $request): Response
    {
        return $this->response ??= ($this->next)();
    }

    /**
     * Whatever the middleware does, the action runs once and its answer stays.
     *
     * @internal
     * @param Closure(): Response $inside
     */
    public static function around(Middleware $middleware, IncomingRequest $request, Closure $inside): Response
    {
        $next = new self($inside);

        try {
            $returned = $middleware->handle($request, $next);

            return $next->handle($request)->withHeadersOf($returned);
        } catch (Throwable $error) {
            Log::exception($error);

            return $next->handle($request);
        }
    }
}
