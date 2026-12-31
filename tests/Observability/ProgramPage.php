<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Closure;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;

/** What Prometheus reads about the program that runs the tests. */
final class ProgramPage
{
    /** @param Closure(Metrics): void $measure */
    public static function text(?Closure $measure = null): string
    {
        return new MetricsPage(Metrics::ofTheProgram(), $measure === null ? [] : [$measure])->text();
    }
}
