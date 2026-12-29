<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Psr\Clock\ClockInterface;
use Throwable;

/** @internal */
final readonly class App
{
    public function __construct(
        private Router $router,
        private Endpoints $endpoints,
        private ActionRunner $runner,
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

        $route = $match->route->path;

        try {
            return new Outcome($this->response($request, $match), $route);
        } catch (Throwable $error) {
            return Outcome::refused(self::problem($error), $route);
        }
    }

    private function response(Request $request, RouteMatch $match): Response
    {
        if (!$match->route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        Accept::check($request->header('Accept'));
        set_time_limit($match->route->timeoutSeconds);

        $action = $this->endpoints->of($match)->prepare($request, $match->values, new Caller($this->clock->now()));

        return $this->runner->run($match->route, $request, $action);
    }

    private static function problem(Throwable $error): Problem
    {
        $refusal = ExceptionMapper::of($error);

        if ($refusal === null || ExceptionMapper::isOutage($error)) {
            Log::exception($error);
        }

        return $refusal ?? Problem::internal();
    }
}
