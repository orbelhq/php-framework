<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Tools;

use Closure;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Route;

/**
 * Lets an AI use the routes that are tools, at the addresses of its own protocol.
 *
 * @internal
 */
interface ToolServer
{
    /**
     * @param Closure(Request, Route): OutgoingResponse $call answers as if this request had come from the network,
     *     and only by this route
     * @return ?OutgoingResponse null for an address that is not its own
     */
    public function answer(Request $request, Steps $steps, Closure $call): ?OutgoingResponse;
}
