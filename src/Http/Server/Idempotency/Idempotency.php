<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Idempotency;

use Closure;
use Orbel\Http\Message\OutgoingResponse;

/**
 * Does a request that comes twice only once.
 *
 * @internal
 */
interface Idempotency
{
    /**
     * @param Closure(Closure(): OutgoingResponse): OutgoingResponse $transaction the one of the route
     * @param Closure(): OutgoingResponse $action
     * @return OutgoingResponse the one of the first request that had this key
     */
    public function once(IdempotencyKey $key, Closure $transaction, Closure $action): OutgoingResponse;
}
