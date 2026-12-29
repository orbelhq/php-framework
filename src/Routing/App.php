<?php

declare(strict_types=1);

namespace Orbel\Routing;

use DateTimeImmutable;
use DateTimeZone;
use Orbel\Action\Caller;
use Orbel\Http\Accept;
use Orbel\Http\ExceptionMapper;
use Orbel\Http\Outcome;
use Orbel\Http\Problem;
use Orbel\Http\Request;
use Orbel\Http\Response;
use Orbel\Observability\Log;
use Throwable;

/** @internal */
final readonly class App
{
    private const array HEALTH = ['/health/live', '/health/ready'];

    public function __construct(private Router $router) {}

    public function handle(Request $request): Outcome
    {
        if (in_array($request->path, self::HEALTH, true)) {
            return new Outcome(new Response(204));
        }

        try {
            $match = $this->router->find($request->method, $request->path);
        } catch (Problem $problem) {
            return Outcome::refused($problem);
        }

        $route = $match->endpoint->route->path;

        try {
            return new Outcome(self::response($request, $match), $route);
        } catch (Throwable $error) {
            return Outcome::refused(self::problem($error), $route);
        }
    }

    private static function response(Request $request, RouteMatch $match): Response
    {
        if (!$match->endpoint->route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        Accept::check($request->header('Accept'));
        set_time_limit($match->endpoint->route->timeoutSeconds);

        $caller = new Caller(new DateTimeImmutable('now', new DateTimeZone('UTC')));

        return $match->endpoint->response($request, $match->values, $caller);
    }

    private static function problem(Throwable $error): Problem
    {
        $refusal = ExceptionMapper::of($error);

        if ($refusal !== null) {
            return $refusal;
        }

        Log::exception($error);

        return Problem::internal();
    }
}
