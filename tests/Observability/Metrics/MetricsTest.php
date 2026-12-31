<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

use Orbel\Jobs\Worker\ChildProcess;
use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Jobs\Children;
use Override;
use PHPUnit\Framework\TestCase;

final class MetricsTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testCounts(): void
    {
        $metrics = Metrics::empty();

        $metrics->add(Metric::Events, ['OrderPlaced']);
        $metrics->add(Metric::Events, ['OrderPlaced'], 2);

        self::assertStringContainsString("events_total{event=\"OrderPlaced\"} 3\n", self::text($metrics));
    }

    public function testShowsZeroBeforeTheFirstTime(): void
    {
        $metrics = Metrics::ofTheProgram();

        $metrics->add(Metric::Events, ['OrderPlaced'], 0);

        self::assertStringContainsString("events_total{event=\"OrderPlaced\"} 0\n", self::text($metrics));
    }

    public function testKeepsTheLastValueOfWhatIsSet(): void
    {
        $metrics = Metrics::empty();

        $metrics->set(Metric::JobsPending, 5);
        $metrics->set(Metric::JobsPending, 2);

        self::assertStringContainsString("events_pending 2\n", self::text($metrics));
    }

    public function testPutsADurationInEachBucketThatIsLongEnough(): void
    {
        $metrics = Metrics::empty();

        $metrics->observe(Metric::ConnectionWait, 0.3);

        $text = self::text($metrics);
        self::assertStringContainsString("wait_time_seconds_bucket{le=\"0.25\"} 0\n", $text);
        self::assertStringContainsString("wait_time_seconds_bucket{le=\"0.5\"} 1\n", $text);
        self::assertStringContainsString("wait_time_seconds_sum 0.3\n", $text);
    }

    public function testMeasuresARequestUpToTenSecondsFromFiveMilliseconds(): void
    {
        $metrics = Metrics::empty();

        $metrics->observe(Metric::RequestDuration, 0.2, ['GET', '/v1/orders', '200']);

        preg_match_all('/^http.*le="([^"]+)"/m', self::text($metrics), $limits);
        self::assertSame(['0.005', '+Inf', 15], [array_first($limits[1]), array_last($limits[1]), count($limits[1])]);
    }

    public function testCountsWhatSeveralThreadsDoAtOnce(): void
    {
        $children = array_map(self::countInAnotherProcess(...), range(1, 8));
        array_map(Children::waitForEnd(...), $children);

        $text = self::text(Metrics::ofTheProgram());

        self::assertSame(8, preg_match_all('/^events_total\{event="Event\d"\} 500$/m', $text));
        self::assertStringContainsString("wait_time_seconds_count 4000\n", $text);
    }

    private static function countInAnotherProcess(int $number): ChildProcess
    {
        return Children::start(static function () use ($number): void {
            for ($time = 0; $time < 500; $time++) {
                Metrics::ofTheProgram()->add(Metric::Events, ["Event{$number}"]);
                Metrics::ofTheProgram()->observe(Metric::ConnectionWait, 0.001);
            }
        });
    }

    private static function text(Metrics $metrics): string
    {
        return new MetricsPage($metrics, [])->text();
    }
}
