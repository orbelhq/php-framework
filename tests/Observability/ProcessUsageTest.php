<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Metrics;
use Orbel\Observability\MetricsPage;
use Orbel\Observability\ProcessUsage;
use PHPUnit\Framework\TestCase;

final class ProcessUsageTest extends TestCase
{
    public function testGivesTheMemoryInBytes(): void
    {
        $before = self::number('process_resident_memory_bytes');
        $text = str_repeat('x', 50_000_000);

        $more = self::number('process_resident_memory_bytes') - $before;

        self::assertEqualsWithDelta(strlen($text), $more, 5_000_000);
    }

    public function testGivesTheProcessorTimeInSeconds(): void
    {
        $before = self::number('process_cpu_seconds_total');
        $start = hrtime(true);

        while (hrtime(true) - $start < 300_000_000) {
            hash('sha256', 'work');
        }

        self::assertEqualsWithDelta(0.3, self::number('process_cpu_seconds_total') - $before, 0.15);
    }

    private static function number(string $name): float
    {
        $text = new MetricsPage(Metrics::empty(), [ProcessUsage::measure(...)])->text();
        preg_match("/^{$name} (\S+)$/m", $text, $found);

        return (float) ($found[1] ?? self::fail("{$name} is not there."));
    }
}
