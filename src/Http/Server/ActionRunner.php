<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\IfMatch;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Http\Message\Response;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;
use Orbel\Routing\Route;

/** @internal */
final readonly class ActionRunner
{
    public function __construct(
        private Transaction $transaction,
        private ReadSide $reads,
        private ?Idempotency $idempotency,
    ) {}

    /** @param Closure(): Response $action */
    public function run(Route $route, Request $request, Closure $action): Response
    {
        $work = fn(): Response => $this->execute($route, $request, $action);

        return $this->reads->withStatementLimit($route->statementSeconds, $work);
    }

    /** @param Closure(): Response $action */
    private function execute(Route $route, Request $request, Closure $action): Response
    {
        $this->refuseUnusedKey($request);

        if ($route->isRead) {
            return $this->read($route, $action);
        }

        if (!$route->isInTransaction) {
            return $action();
        }

        $expected = $route->checksIfMatch ? IfMatch::read($request) : null;
        $key = IdempotencyKey::of($request);

        if ($key === null || $this->idempotency === null) {
            return $this->transaction->run($action, $route->isolation, $expected);
        }

        $fingerprint = $request->fingerprint($route->maxBytes);
        $idempotency = $this->idempotency;
        $once = static fn(): Response => $idempotency->once($key, $fingerprint, $action);

        return $this->transaction->run($once, $route->isolation, $expected);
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
