<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Observability\Log;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Routing\Router;
use Orbel\Security\Limits\TooManyRequests;
use Throwable;

/** @internal */
final readonly class App
{
    public function __construct(
        private Router $router,
        private Endpoints $endpoints,
        private ActionRunner $runner,
        private DirectAnswers $direct,
        private CallerRecognition $callers,
        private RateLimiter $limits,
        private Origins $origins,
    ) {}

    public function handle(Request $request, Steps $steps): OutgoingResponse
    {
        return $this->direct->to($request) ?? ($this->origins->isPreflight($request)
            ? $this->preflight($request)
            : $this->route($request, $steps));
    }

    private function preflight(Request $request): OutgoingResponse
    {
        try {
            return Origins::preflight($this->router->routesAt($request));
        } catch (Throwable $error) {
            return self::refusal($error);
        }
    }

    private function route(Request $request, Steps $steps): OutgoingResponse
    {
        try {
            $match = $this->router->find($request);
        } catch (Throwable $error) {
            return self::refusal($error);
        }

        $steps->nameRoute($match->route->path);
        $limits = $this->limits->forRequest($match->route);
        $scope = new RequestScope($request, $match, $limits, $steps);
        $response = $this->runner->inTime($match->route, fn(): OutgoingResponse => $this->response($scope));

        $announced = $limits->announceOn($response);
        $end = $match->route->deprecation;

        return $end === null ? $announced : DeprecationHeaders::addTo($announced, $end);
    }

    private function response(RequestScope $scope): OutgoingResponse
    {
        try {
            $admitted = $this->admitted($scope);
        } catch (Throwable $error) {
            return self::refusal($error);
        }

        $scope->steps->enter(RequestStep::Middlewares);
        $request = $scope->request;
        $seen = IncomingRequest::forMiddlewares($scope->match->route->path, $admitted->caller, $request->header(...));
        $answer = static function () use ($scope, $seen, $admitted): OutgoingResponse {
            $response = self::answer($scope, $seen, $admitted);
            $scope->steps->enter(RequestStep::Middlewares);

            return $response;
        };

        return $this->endpoints->throughMiddlewares($scope->match, $seen, $answer);
    }

    private function admitted(RequestScope $scope): AdmittedRequest
    {
        $scope->steps->enter(RequestStep::Caller);
        $known = $this->callers->of($scope);
        $scope->steps->enter(RequestStep::DefaultLimit);
        $scope->limits->countForEveryRoute($known);

        $admitted = $this->endpoints->of($scope->match, $known->caller)->admit($scope, $known);
        $this->callers->noteUse($scope, $known);

        return $admitted;
    }

    private static function answer(
        RequestScope $scope,
        IncomingRequest $seen,
        AdmittedRequest $admitted,
    ): OutgoingResponse {
        try {
            return ($admitted->answer)($seen);
        } catch (Throwable $error) {
            self::logRefusal($scope, $seen, $error);

            return self::refusal($error);
        }
    }

    private static function logRefusal(RequestScope $scope, IncomingRequest $seen, Throwable $error): void
    {
        if ($error instanceof TooManyRequests) {
            RefusalLog::tooMany($seen->caller, $seen->route);

            return;
        }

        self::logInvalidInput($scope, $seen, $error);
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
