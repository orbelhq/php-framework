<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Http\Message\Response;

/**
 * Does a request that comes twice only once.
 *
 * @internal
 */
interface Idempotency
{
    /**
     * @param Closure(Closure(): Response): Response $transaction does a work in the transaction of the route
     * @param Closure(): Response $action
     * @return Response the one of the first request that had this key
     */
    public function once(IdempotencyKey $key, Closure $transaction, Closure $action): Response;
}
