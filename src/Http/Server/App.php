<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\Accept;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\Log;
use Orbel\Observability\RequestStep;
use Orbel\Observability\Steps;
use Orbel\Persistence\InvalidCursor;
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
        private Origins $origins,
    ) {}

    public function handle(Request $request, Steps $steps): Outcome
    {
        return match ($request->path) {
            '/health/live' => new Outcome(new OutgoingResponse(204)),
            '/health/ready' => new Outcome($this->readiness->answer()),
            default => $this->origins->isPreflight($request)
                ? $this->preflight($request)
                : $this->route($request, $steps),
        };
    }

    private function preflight(Request $request): Outcome
    {
        try {
            return new Outcome(Origins::preflight($this->router->routesAt($request)));
        } catch (Throwable $error) {
            return new Outcome(self::refusal($error));
        }
    }

    private function route(Request $request, Steps $steps): Outcome
    {
        try {
            $match = $this->router->find($request);
        } catch (Throwable $error) {
            return new Outcome(self::refusal($error));
        }

        $limits = $this->limits->forRequest($match->route);
        $scope = new RequestScope($request, $match, $limits, $steps);
        $response = $this->runner->inTime($match->route, fn(): OutgoingResponse => $this->response($scope));

        return new Outcome($limits->announceOn($response), $match->route->path);
    }

    private function response(RequestScope $scope): OutgoingResponse
    {
        try {
            $caller = $this->caller($scope);
        } catch (Throwable $error) {
            return self::refusal($error);
        }

        $scope->steps->enter(RequestStep::Middlewares);
        $seen = new IncomingRequest($scope->match->route->path, $caller, $scope->request->header(...));
        $answer = function () use ($scope, $seen): OutgoingResponse {
            $response = $this->answer($scope, $seen);
            $scope->steps->enter(RequestStep::Middlewares);

            return $response;
        };

        return $this->endpoints->throughMiddlewares($scope->match, $seen, $answer);
    }

    private function caller(RequestScope $scope): Caller
    {
        $request = $scope->request;
        $scope->steps->enter(RequestStep::Caller);
        $caller = $this->callers->caller($request->header('Authorization'), $request->clientIp);
        $scope->steps->enter(RequestStep::DefaultLimit);
        $scope->limits->countForEveryRoute($caller);

        if ($caller->id === '' && !$scope->match->route->isPublic) {
            $asked = ['WWW-Authenticate' => 'Bearer'];

            throw new Problem(401, 'unauthenticated', 'Sign in to use this address.', headers: $asked);
        }

        return $caller;
    }

    private function answer(RequestScope $scope, IncomingRequest $seen): OutgoingResponse
    {
        try {
            return $this->serve($scope, $seen);
        } catch (Throwable $error) {
            self::logInvalidInput($scope, $seen, $error);

            return self::refusal($error);
        }
    }

    private function serve(RequestScope $scope, IncomingRequest $seen): OutgoingResponse
    {
        [$request, $match, $caller] = [$scope->request, $scope->match, $seen->caller];
        $endpoint = $this->endpoints->of($match);

        $scope->steps->enter(RequestStep::Guards);
        $endpoint->guards->check($seen);

        $scope->steps->enter(RequestStep::Input);
        Accept::check($request->header('Accept'));

        return LargeBodies::atOnce()->run(
            $request,
            $match->route->maxBytes,
            fn(): OutgoingResponse => $this->serveInput($scope, $caller),
        );
    }

    private function serveInput(RequestScope $scope, Caller $caller): OutgoingResponse
    {
        $input = $this->endpoints->of($scope->match)->input->read($scope->request, $scope->match->values);
        $preconditions = $this->runner->readPreconditions($scope, $caller);

        $scope->steps->enter(RequestStep::RouteLimits);
        $scope->limits->countForThisRoute($caller, $input->fields());

        $action = $this->action($scope, $caller, $input);
        $run = function () use ($scope, $preconditions, $action): OutgoingResponse {
            $scope->steps->enter(RequestStep::Transaction);

            return $this->runner->run($scope->match->route, $preconditions, $action);
        };

        return $scope->limits->protectAccount($caller, $input->fields(), $run);
    }

    /** @return Closure(): OutgoingResponse */
    private function action(RequestScope $scope, Caller $caller, Arguments $input): Closure
    {
        $endpoint = $this->endpoints->of($scope->match);

        return static function () use ($scope, $endpoint, $caller, $input): OutgoingResponse {
            $scope->steps->enter(RequestStep::Action);

            try {
                $shown = $endpoint->run($caller, $input);
            } catch (Throwable $error) {
                // The transaction is undone, and sometimes starts again.
                $scope->steps->enter(RequestStep::Transaction);

                throw $error;
            }

            $scope->steps->enter(RequestStep::Response);

            return $endpoint->response($scope->request, $shown);
        };
    }

    /** Only a refusal of the step that reads the request counts here, and a cursor, that the query reads (O12). */
    private static function logInvalidInput(RequestScope $scope, IncomingRequest $seen, Throwable $error): void
    {
        $isCursor = $error instanceof InvalidCursor;
        $problem = $isCursor || $scope->steps->isIn(RequestStep::Input) ? ExceptionMapper::of($error) : null;

        if ($problem !== null && $problem->isAboutInput()) {
            RefusalLog::invalid($seen, $problem->errorCode, $isCursor ? ['cursor'] : $problem->knownWrongFields());
        }
    }

    private static function refusal(Throwable $error): OutgoingResponse
    {
        $problem = ExceptionMapper::of($error);

        if ($problem === null || ExceptionMapper::isOutage($error)) {
            Log::exception($error);
        }

        return ($problem ?? Problem::internal())->response();
    }
}
