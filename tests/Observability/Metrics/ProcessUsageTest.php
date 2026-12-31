<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Metrics;

use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Observability\Metrics\ProcessUsage;
use Orbel\Tests\Jobs\Children;
use PHPUnit\Framework\TestCase;

final class ProcessUsageTest extends TestCase
{
    public function testGivesTheMemoryInBytes(): void
    {
        $before = self::number('process_resident_memory_bytes');
        $text = str_repeat('x', 50_000_000);

        $more = self::number('process_resident_memory_bytes') - $before;

        self::assertEqualsWithDelta(strlen($text), $more, 10_000_000);
    }

    public function testGivesTheProcessorTimeInSeconds(): void
    {
        $before = self::number('process_cpu_seconds_total');
        self::work();

        self::assertEqualsWithDelta(0.3, self::number('process_cpu_seconds_total') - $before, 0.15);
    }

    public function testCountsOnceWhatTwoProcessesShare(): void
    {
        $text = str_repeat('x', 50_000_000);
        $other = Children::start(static function () use ($text): void {
            usleep(600_000 + strlen($text) % 2);
        });
        usleep(300_000);

        $both = self::number('process_resident_memory_bytes', $other->id);
        Children::waitForEnd($other);

        $alone = self::number('process_resident_memory_bytes');
        self::assertEqualsWithDelta($alone, $both, $alone / 3);
    }

    public function testKeepsTheProcessorTimeOfAProcessThatEnded(): void
    {
        $before = self::number('process_cpu_seconds_total');

        Children::waitForEnd(Children::start(self::work(...)));

        self::assertEqualsWithDelta(0.3, self::number('process_cpu_seconds_total') - $before, 0.15);
    }

    public function testSaysNothingAboutAProcessThatIsGone(): void
    {
        $page = new MetricsPage(Metrics::empty(), [new ProcessUsage([999_999_999])->measure(...)]);

        self::assertStringNotContainsString('process_', $page->text());
    }

    /** Its own time, because a busy machine gives less of it than the clock says. */
    private static function work(): void
    {
        $start = self::seconds();

        while (self::seconds() - $start < 0.3) {
            hash('sha256', 'work');
        }
    }

    private static function seconds(): float
    {
        $usage = array_filter((array) getrusage(), is_int(...));
        $seconds = ($usage['ru_utime.tv_sec'] ?? 0) + ($usage['ru_stime.tv_sec'] ?? 0);

        return $seconds + (($usage['ru_utime.tv_usec'] ?? 0) + ($usage['ru_stime.tv_usec'] ?? 0)) / 1e6;
    }

    private static function number(string $name, int ...$others): float
    {
        $usage = new ProcessUsage([posix_getpid(), ...array_values($others)]);
        $text = new MetricsPage(Metrics::empty(), [$usage->measure(...)])->text();
        preg_match("/^{$name} (\S+)$/m", $text, $found);

        return (float) ($found[1] ?? self::fail("{$name} is not there."));
    }
}
