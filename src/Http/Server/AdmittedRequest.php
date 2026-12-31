<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\OutgoingResponse;

/**
 * A request whose address accepts who calls. Nothing is done before the middlewares let it go on.
 *
 * @internal
 */
final readonly class AdmittedRequest
{
    /** @param Closure(IncomingRequest): OutgoingResponse $answer */
    public function __construct(public Caller $caller, public Closure $answer) {}
}
