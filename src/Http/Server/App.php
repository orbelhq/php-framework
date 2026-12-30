<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Domain\Error\DomainError;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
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
        private RateLimiter $limits,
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

        $limits = $this->limits->forRequest($match->route);
        $response = $this->response(new RequestScope($request, $match, $limits));

        return new Outcome($limits->announceOn($response), $match->route->path);
    }

    private function response(RequestScope $scope): Response
    {
        try {
            $caller = $this->caller($scope);
        } catch (Throwable $error) {
            return self::refusal($error);
        }

        $seen = new IncomingRequest($scope->match->route->path, $caller, $scope->request->header(...));
        $endpoint = $this->endpoints->of($scope->match);
        $answer = fn(): Response => $this->answer($scope, $seen);
        $insideRoute = static fn(): Response => $endpoint->middlewares->around($seen, $answer);

        return $this->globalMiddlewares->around($seen, $insideRoute);
    }

    private function caller(RequestScope $scope): Caller
    {
        $request = $scope->request;
        $caller = $this->callers->caller($request->header('Authorization'), $request->clientIp);
        $scope->limits->countForEveryRoute($caller);

        if ($caller->id === '' && !$scope->match->route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        return $caller;
    }

    private function answer(RequestScope $scope, IncomingRequest $seen): Response
    {
        [$request, $match] = [$scope->request, $scope->match];
        $endpoint = $this->endpoints->of($match);

        try {
            $endpoint->guards->check($seen);
            Accept::check($request->header('Accept'));
            $input = $endpoint->input->read($request, $match->values);
            $scope->limits->countForThisRoute($seen->caller, $input->fields());
            $action = $endpoint->action($request, $seen->caller, $input);

            $run = fn(): Response => $this->runner->run($scope, $seen->caller, $action);

            return $scope->limits->protectAccount($seen->caller, $input->fields(), $run);
        } catch (Throwable $error) {
            self::logInvalidInput($seen, $error);

            return self::refusal($error);
        }
    }

    /** The business that refuses a request is not a request that is not valid. */
    private static function logInvalidInput(IncomingRequest $seen, Throwable $error): void
    {
        $problem = $error instanceof DomainError ? null : ExceptionMapper::of($error);

        if ($problem !== null && $problem->isAboutInput()) {
            RefusalLog::invalid($seen->caller, $seen->route, $problem);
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
