<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Observability\Steps;
use Orbel\Routing\RouteMatch;

/**
 * What one request carries from its address to its answer.
 *
 * @internal
 */
final readonly class RequestScope
{
    public function __construct(
        public Request $request,
        public RouteMatch $match,
        public RequestLimits $limits,
        public Steps $steps,
    ) {}
}
