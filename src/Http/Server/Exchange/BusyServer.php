<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Router;

/**
 * Refuses the requests that waited too long for a thread (H25).
 *
 * @internal
 */
final readonly class BusyServer
{
    public function __construct(private Router $router) {}

    public function refuse(Request $request, Steps $steps): OutgoingResponse
    {
        $steps->nameRoute($this->router->pathOf($request));

        return Problem::busy()->response();
    }
}
