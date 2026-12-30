<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\OutgoingResponse;

/** @internal */
final readonly class Outcome
{
    /** @param string $route the address as its route writes it, when one was found */
    public function __construct(public OutgoingResponse $response, public string $route = '') {}
}
