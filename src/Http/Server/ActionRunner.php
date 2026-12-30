<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Message\IfMatch;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Routing\Route;
use Orbel\Routing\RouteTransaction;
use Orbel\Security\SignInMethod;

/** @internal */
final readonly class ActionRunner
{
    public function __construct(
        private RouteTransaction $transaction,
        private ?Idempotency $idempotency,
        private CallTime $callTime,
    ) {}

    /** @param Closure(): Response $work */
    public function inTime(Route $route, Closure $work): Response
    {
        set_time_limit($route->timeoutSeconds);

        return $this->callTime->during($route->timeoutSeconds, $route->callSeconds, $work);
    }

    /** Refuses a wrong header before anything is counted, as a wrong field. */
    public function readPreconditions(RequestScope $scope, Caller $caller): Preconditions
    {
        [$route, $request] = [$scope->match->route, $scope->request];
        $this->refuseUnusedKey($route, $request);

        if (!$route->isInTransaction) {
            return new Preconditions();
        }

        $version = $route->checksIfMatch ? IfMatch::read($request) : null;
        $key = IdempotencyKey::of($request, $caller);

        return new Preconditions($version, $key, (string) $key?->requestHash($request, $route->maxBytes));
    }

    /** @param Closure(): Response $action */
    public function run(Route $route, Preconditions $preconditions, Closure $action): Response
    {
        return $this->transaction->run($route, $this->once($preconditions, $action), $preconditions->version);
    }

    /** A caller whose key is ignored would believe that it can send the request again. */
    private function refuseUnusedKey(Route $route, Request $request): void
    {
        if (IdempotencyKey::isIn($request) && !$this->keepsTheAnswerOf($route)) {
            throw new Problem(400, 'idempotency_not_enabled', 'This address does not accept Idempotency-Key.');
        }
    }

    /** Only an action with the name of a sign-in can open a session, and its answer holds the token. */
    private function keepsTheAnswerOf(Route $route): bool
    {
        return $this->idempotency !== null && $route->isInTransaction && SignInMethod::of($route->action) === '';
    }

    /**
     * @param Closure(): Response $action
     * @return Closure(): Response
     */
    private function once(Preconditions $preconditions, Closure $action): Closure
    {
        [$idempotency, $key] = [$this->idempotency, $preconditions->key];

        return $key === null || $idempotency === null
            ? $action
            : static fn(): Response => $idempotency->once($key, $preconditions->requestHash, $action);
    }
}
