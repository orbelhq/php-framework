<?php

declare(strict_types=1);

namespace Orbel\Observability;

/**
 * What the whole program takes from its machine (M11).
 *
 * @internal
 */
final class ProcessUsage
{
    /** Its second number is what the program holds in memory, in pages. Only Linux has this file. */
    private const string PAGES = '/proc/self/statm';

    public static function measure(Metrics $metrics): void
    {
        $metrics->add(Metric::ProcessorTime, amount: self::processorSeconds());

        if (!is_readable(self::PAGES)) {
            return;
        }

        $pages = (int) (explode(' ', (string) file_get_contents(self::PAGES))[1] ?? 0);
        $metrics->set(Metric::Memory, $pages * posix_sysconf(POSIX_SC_PAGESIZE));
    }

    private static function processorSeconds(): float
    {
        $ofThisProgram = array_intersect_key((array) posix_times(), ['utime' => true, 'stime' => true]);

        return array_sum(array_filter($ofThisProgram, is_int(...))) / posix_sysconf(POSIX_SC_CLK_TCK);
    }
}
