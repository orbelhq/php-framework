<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Runs an action with the limit of time and the isolation that its route says.
 *
 * @internal
 */
final readonly class RouteTransaction
{
    public function __construct(private Transaction $transaction, private ReadSide $reads) {}

    /**
     * @template T
     * @param Closure(): T $action
     * @param ?int $expected the version that the caller read
     * @return T
     */
    public function run(Route $route, Closure $action, ?int $expected = null): mixed
    {
        $work = match (true) {
            $route->isRead => fn(): mixed => $this->read($route, $action),
            $route->isInTransaction
                => fn(): mixed => $this->transaction->run($action, $route->isolation, $expected),
            default => $action,
        };

        return $this->reads->withStatementLimit($route->statementSeconds, $work);
    }

    /**
     * For an action that no route names.
     *
     * @template T
     * @param Closure(): T $action
     * @return T
     */
    public function runAlone(Closure $action): mixed
    {
        return $this->transaction->run($action);
    }

    /**
     * @template T
     * @param Closure(): T $action
     * @return T
     */
    private function read(Route $route, Closure $action): mixed
    {
        $work = $route->isolation === Isolation::RepeatableRead
            ? fn(): mixed => $this->reads->repeatableRead($action)
            : $action;

        return $route->readsCopy ? $this->reads->fromReplica($work) : $work();
    }
}
