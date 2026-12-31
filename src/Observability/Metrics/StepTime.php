<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

/**
 * One passage in a step: the middlewares have two.
 *
 * @internal
 */
final readonly class StepTime
{
    /**
     * @param int $start in nanoseconds
     * @param int $end in nanoseconds
     */
    public function __construct(public string $step, public int $start, public int $end) {}
}
