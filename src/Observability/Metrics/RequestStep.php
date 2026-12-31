<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

/**
 * The steps of a request, in their order (Y11). The middlewares run before the guards, then after the answer.
 *
 * @internal
 */
enum RequestStep: string
{
    /** Before a busy server takes the request. */
    case Queue = 'queue';
    case Route = 'route';
    case Caller = 'caller';
    case DefaultLimit = 'default_limit';
    case Middlewares = 'middlewares';
    case Guards = 'guards';
    case Input = 'input';
    case RouteLimits = 'route_limits';
    case Transaction = 'transaction';
    case Action = 'action';
    case Response = 'response';
    case Send = 'send';
}
