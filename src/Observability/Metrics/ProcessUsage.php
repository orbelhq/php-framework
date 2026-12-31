<?php

declare(strict_types=1);

namespace Orbel\Observability\Metrics;

use RuntimeException;
use SplFileObject;

/**
 * What a program takes from its machine (M11). Only Linux says it.
 *
 * @internal
 */
final readonly class ProcessUsage
{
    /** @param list<int> $processes */
    public function __construct(private array $processes) {}

    public function measure(Metrics $metrics): void
    {
        $bytes = array_sum(array_map(self::bytes(...), $this->processes));

        if ($bytes === 0) {
            return;
        }

        $ticks = array_sum(array_map(self::ticks(...), $this->processes));
        $metrics->set(Metric::Memory, $bytes);
        $metrics->add(Metric::ProcessorTime, amount: $ticks / posix_sysconf(POSIX_SC_CLK_TCK));
    }

    /** What several processes share is divided between them, so that their sum is right. */
    private static function bytes(int $process): int
    {
        try {
            $memory = (string) new SplFileObject("/proc/{$process}/smaps_rollup")->fread(4_096);
            preg_match('/^Pss:\s+(\d+) kB$/m', $memory, $found);

            return (int) ($found[1] ?? 0) * 1_024;
        } catch (RuntimeException) {
            // Without the rights to read it, what is shared counts several times.
            return (int) (self::numbers("/proc/{$process}/statm")[1] ?? 0) * posix_sysconf(POSIX_SC_PAGESIZE);
        }
    }

    /** With the time of the processes that it started, and that ended. */
    private static function ticks(int $process): int
    {
        return array_sum(array_slice(self::numbers("/proc/{$process}/stat"), offset: 11, length: 4));
    }

    /** @return list<int> after the name of the program, which can hold spaces */
    private static function numbers(string $file): array
    {
        $text = is_readable($file) ? (string) file_get_contents($file) : '';

        return array_map(intval(...), explode(' ', trim((string) preg_replace('/\A.*\) /s', '', $text))));
    }
}
