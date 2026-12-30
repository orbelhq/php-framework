<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\IfMatch;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;
use Orbel\Security\SignInMethod;

/** @internal */
final readonly class ActionRunner
{
    public function __construct(
        private Transaction $transaction,
        private ReadSide $reads,
        private ?Idempotency $idempotency,
    ) {}

    /** @param Closure(): Response $action */
    public function run(RequestScope $scope, Caller $caller, Closure $action): Response
    {
        $this->refuseUnusedKey($scope->request);
        $work = fn(): Response => $this->execute($scope, $caller, $action);

        return $this->reads->withStatementLimit($scope->match->route->statementSeconds, $work);
    }

    /** @param Closure(): Response $action */
    private function execute(RequestScope $scope, Caller $caller, Closure $action): Response
    {
        $route = $scope->match->route;

        if ($route->isRead) {
            return $this->read($route, $action);
        }

        if (!$route->isInTransaction) {
            return $action();
        }

        $expected = $route->checksIfMatch ? IfMatch::read($scope->request) : null;

        return $this->transaction->run($this->once($scope, $caller, $action), $route->isolation, $expected);
    }

    /**
     * @param Closure(): Response $action
     * @return Closure(): Response
     */
    private function once(RequestScope $scope, Caller $caller, Closure $action): Closure
    {
        [$route, $request] = [$scope->match->route, $scope->request];
        $opensASession = SignInMethod::of($route->action) !== '';
        $key = $opensASession ? null : IdempotencyKey::of($request, $caller);

        if ($key === null || $this->idempotency === null) {
            return $action;
        }

        $requestHash = $key->requestHash($request, $route->maxBytes);
        $idempotency = $this->idempotency;

        return static fn(): Response => $idempotency->once($key, $requestHash, $action);
    }

    /** A caller whose key is ignored would believe that it can send the request again. */
    private function refuseUnusedKey(Request $request): void
    {
        if ($this->idempotency === null && IdempotencyKey::isIn($request)) {
            throw new Problem(400, 'idempotency_not_enabled', 'This API does not accept Idempotency-Key.');
        }
    }

    /** @param Closure(): Response $action */
    private function read(Route $route, Closure $action): Response
    {
        $work = $route->isolation === Isolation::RepeatableRead
            ? fn(): Response => $this->reads->repeatableRead($action)
            : $action;

        return $route->readsCopy ? $this->reads->fromReplica($work) : $work();
    }
}
