<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * Runs a command in many processes at once, for a test of what concurrent workers do.
 */
final class Processes
{
    /**
     * @param list<string> $command
     *
     * @return list<int> the exit code of each process, in ascending order
     */
    public static function exits(array $command, int $count): array
    {
        $started = array_map(static fn(): mixed => proc_open($command, [], $pipes), range(1, $count));
        $exit = static fn(mixed $process): int => is_resource($process) ? proc_close($process) : -1;
        $exits = array_map($exit, $started);
        sort($exits);

        return $exits;
    }
}
