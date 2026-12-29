<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Action\Caller;
use Orbel\Http\Accept;
use Orbel\Http\ExceptionMapper;
use Orbel\Http\Outcome;
use Orbel\Http\Problem;
use Orbel\Http\Readiness;
use Orbel\Http\Request;
use Orbel\Http\Response;
use Orbel\Observability\Log;
use Psr\Clock\ClockInterface;
use Throwable;

/** @internal */
final readonly class App
{
    public function __construct(
        private Router $router,
        private Execution $execution,
        private Readiness $readiness,
        private ClockInterface $clock,
    ) {}

    public function handle(Request $request): Outcome
    {
        return match ($request->path) {
            '/health/live' => new Outcome(new Response(204)),
            '/health/ready' => $this->readiness->outcome(),
            default => $this->route($request),
        };
    }

    private function route(Request $request): Outcome
    {
        try {
            $match = $this->router->find($request);
        } catch (Throwable $error) {
            return Outcome::refused(self::problem($error));
        }

        $route = $match->endpoint->route->path;

        try {
            return new Outcome($this->response($request, $match), $route);
        } catch (Throwable $error) {
            return Outcome::refused(self::problem($error), $route);
        }
    }

    private function response(Request $request, RouteMatch $match): Response
    {
        if (!$match->endpoint->route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        Accept::check($request->header('Accept'));
        set_time_limit($match->endpoint->route->timeoutSeconds);

        $action = $match->endpoint->prepare($request, $match->values, new Caller($this->clock->now()));

        return $this->execution->run($match->endpoint->route, $request, $action);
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
