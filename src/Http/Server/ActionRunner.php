<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\IfMatch;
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
        private Idempotency $idempotency,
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
        if ($route->isRead) {
            return $this->read($route, $action);
        }

        if (!$route->isInTransaction) {
            return $action();
        }

        $expected = IfMatch::read($request);
        $key = IdempotencyKey::of($request);

        if ($key === null) {
            return $this->transaction->run($action, $route->isolation, $expected);
        }

        $fingerprint = $request->fingerprint($route->maxBytes);
        $once = fn(): Response => $this->idempotency->once($key, $fingerprint, $action);

        return $this->transaction->run($once, $route->isolation, $expected);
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
