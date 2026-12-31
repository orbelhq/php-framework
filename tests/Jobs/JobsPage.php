<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\Queue\JobMetrics;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Persistence\TestDatabase;

final class JobsPage
{
    public static function of(TestDatabase $base): MetricsPage
    {
        $jobs = new JobMetrics($base->readSide, $base->connection->engine);

        return new MetricsPage(Metrics::empty(), [$jobs->measure(...)]);
    }
}
