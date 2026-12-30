<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Orbel\Routing\Route;
use Orbel\Routing\RouteMatch;
use Orbel\Routing\Router;
use Orbel\Security\CallerCheck;
use Throwable;

/** @internal */
final readonly class App
{
    public function __construct(
        private Router $router,
        private Endpoints $endpoints,
        private ActionRunner $runner,
        private Readiness $readiness,
        private CallerCheck $callers,
        private Middlewares $globalMiddlewares,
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
            return new Outcome(self::refusal($error));
        }

        set_time_limit($match->route->timeoutSeconds);

        return new Outcome($this->response($request, $match), $match->route->path);
    }

    private function response(Request $request, RouteMatch $match): Response
    {
        try {
            $caller = $this->caller($request, $match->route);
        } catch (Throwable $error) {
            return self::refusal($error);
        }

        $seen = new IncomingRequest($match->route->path, $caller, $request->header(...));
        $endpoint = $this->endpoints->of($match);
        $answer = fn(): Response => $this->answer($request, $match, $seen);
        $insideRoute = static fn(): Response => $endpoint->middlewares->around($seen, $answer);

        return $this->globalMiddlewares->around($seen, $insideRoute);
    }

    private function caller(Request $request, Route $route): Caller
    {
        $caller = $this->callers->caller($request->header('Authorization'), $request->clientIp);

        if ($caller->id === '' && !$route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        return $caller;
    }

    private function answer(Request $request, RouteMatch $match, IncomingRequest $seen): Response
    {
        $endpoint = $this->endpoints->of($match);

        try {
            $endpoint->guards->check($seen);
            Accept::check($request->header('Accept'));
            $action = $endpoint->prepare($request, $match->values, $seen->caller);

            return $this->runner->run($match->route, $request, $action);
        } catch (Throwable $error) {
            return self::refusal($error);
        }
    }

    private static function refusal(Throwable $error): Response
    {
        $problem = ExceptionMapper::of($error);

        if ($problem === null || ExceptionMapper::isOutage($error)) {
            Log::exception($error);
        }

        return ($problem ?? Problem::internal())->response();
    }
}
