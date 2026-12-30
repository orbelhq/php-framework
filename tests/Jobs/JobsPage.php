<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\JobMetrics;
use Orbel\Observability\Metrics;
use Orbel\Observability\MetricsPage;
use Orbel\Tests\Persistence\TestDatabase;

final class JobsPage
{
    public static function of(TestDatabase $base): MetricsPage
    {
        $jobs = new JobMetrics($base->readSide, $base->connection->engine);

        return new MetricsPage(Metrics::empty(), [$jobs->measure(...)]);
    }
}
