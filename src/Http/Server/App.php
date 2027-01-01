<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Exchange\Origins;
use Orbel\Http\Server\Tools\ToolServer;
use Orbel\Observability\Metrics\RequestStep;
use Orbel\Observability\Metrics\Steps;
use Orbel\Persistence\Statement\InvalidCursor;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Security\Limits\TooManyRequests;
use Throwable;

/** @internal */
final readonly class App
{
    /** @param ?ToolServer $tools null when no route is a tool */
    public function __construct(
        private Router $router,
        private Endpoints $endpoints,
        private ActionRunner $runner,
        private DirectAnswers $direct,
        private Admission $admission,
        private Origins $origins,
        private ?ToolServer $tools,
    ) {}

    public function handle(Request $request, Steps $steps): OutgoingResponse
    {
        $call = fn(Request $one, Route $expected): OutgoingResponse => $this->route($one, $steps, $expected);

        return $this->direct->to($request)
            ?? $this->tools?->answer($request, $steps, $call)
            ?? ($this->origins->isPreflight($request) ? $this->preflight($request) : $this->route($request, $steps));
    }

    private function preflight(Request $request): OutgoingResponse
    {
        try {
            return Origins::preflight($this->router->routesAt($request));
        } catch (Throwable $error) {
            return ErrorAnswer::to($error);
        }
    }

    /** @param ?Route $expected null when any route can answer */
    private function route(Request $request, Steps $steps, ?Route $expected = null): OutgoingResponse
    {
        try {
            $match = $this->matching($request, $expected);
        } catch (Throwable $error) {
            return ErrorAnswer::to($error);
        }

        $steps->nameRoute($match->route->path);
        $limits = $this->admission->limitsOf($match->route);
        $scope = new RequestScope($request, $match, $limits, $steps);
        $response = $this->runner->inTime($match->route, fn(): OutgoingResponse => $this->response($scope));

        $announced = $limits->announceOn($response);
        $end = $match->route->deprecation;

        return $end === null ? $announced : DeprecationHeaders::addTo($announced, $end);
    }

    private function matching(Request $request, ?Route $expected): RouteMatch
    {
        $match = $this->router->find($request);

        // `/v1/orders/export` is another route than `/v1/orders/{orderId}`, and perhaps not a tool.
        return $expected === null || $match->route === $expected ? $match : throw Router::notFound();
    }

    private function response(RequestScope $scope): OutgoingResponse
    {
        try {
            $admitted = $this->admission->of($scope);
        } catch (Throwable $error) {
            return ErrorAnswer::to($error);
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

    private static function answer(
        RequestScope $scope,
        IncomingRequest $seen,
        AdmittedRequest $admitted,
    ): OutgoingResponse {
        try {
            return ($admitted->answer)($seen);
        } catch (Throwable $error) {
            self::logRefusal($scope, $seen, $error);

            return ErrorAnswer::to($error);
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
}
