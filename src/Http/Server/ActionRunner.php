<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Message\IfMatch;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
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

    /** @param Closure(): OutgoingResponse $work */
    public function inTime(Route $route, Closure $work): OutgoingResponse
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

        return new Preconditions($version, IdempotencyKey::of($request, $caller, $route));
    }

    /** @param Closure(): OutgoingResponse $action */
    public function run(Route $route, Preconditions $preconditions, Closure $action): OutgoingResponse
    {
        [$idempotency, $key] = [$this->idempotency, $preconditions->key];
        $transaction = fn(Closure $work): OutgoingResponse => $this->transaction
            ->run($route, $work, $preconditions->version);

        return $key === null || $idempotency === null
            ? $transaction($action)
            : $idempotency->once($key, $transaction, $action);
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
        $opensASession = SignInMethod::of((string) $route->action) !== '';

        return $this->idempotency !== null && $route->isInTransaction && !$opensASession;
    }
}
