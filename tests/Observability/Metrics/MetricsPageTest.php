<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

use Orbel\Observability\Metrics\Metric;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MetricsPageTest extends TestCase
{
    public function testShowsWhatWasCountedWithWhatIsKnownNow(): void
    {
        $counted = Metrics::empty();
        $counted->add(Metric::LogLines, ['info']);

        $page = new MetricsPage($counted, [static fn(Metrics $now) => $now->set(Metric::JobsDead, 1)]);

        self::assertStringEndsWith(<<<'TEXT'
            # HELP events_dead The jobs that are set aside, and wait for a person.
            # TYPE events_dead gauge
            events_dead 1
            # HELP log_lines_total The lines of the logs.
            # TYPE log_lines_total counter
            log_lines_total{level="info"} 1

            TEXT, $page->text());
    }

    public function testShowsTheOtherNumbersWhenOneCannotBeRead(): void
    {
        $logs = Reader::ofTheLogs();
        $page = new MetricsPage(Metrics::empty(), [
            static fn(Metrics $now) => throw new RuntimeException('The database does not answer.'),
            static fn(Metrics $now) => $now->set(Metric::JobsDead, 1),
        ]);

        self::assertStringContainsString("events_dead 1\n", $page->text());
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }
}
