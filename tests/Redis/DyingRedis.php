<?php

declare(strict_types=1);

namespace Orbel\Tests\Redis;

use RuntimeException;

/** Another program that answers the first question like Redis, then dies. */
final readonly class DyingRedis
{
    /** @param resource $program */
    private function __construct(private mixed $program) {}

    /** @param string $end `stays` when its port lets nobody in and answers nothing, `leaves` when it closes */
    public static function at(string $address, string $end): self
    {
        $settings = ['ADDRESS' => $address, 'END' => $end];
        $program = proc_open([PHP_BINARY, __DIR__ . '/dying-redis.php'], [1 => ['pipe', 'w']], $pipes, null, $settings);
        $output = $pipes[1] ?? null;

        if ($program === false || !is_resource($output) || fgets($output) === false) {
            throw new RuntimeException('No program answers like Redis.');
        }

        return new self($program);
    }

    public function stop(): void
    {
        proc_terminate($this->program);
    }
}
