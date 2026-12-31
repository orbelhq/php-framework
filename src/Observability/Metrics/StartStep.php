<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

/**
 * The steps of the start of a program, in their order (Y11).
 *
 * @internal
 */
enum StartStep: string
{
    case Logs = 'logs';
    case Settings = 'settings';
    case Discovery = 'discovery';
    case Assembly = 'assembly';
    case Checks = 'checks';
    case Listen = 'listen';
}
