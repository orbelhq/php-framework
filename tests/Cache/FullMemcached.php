<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use RuntimeException;

/** Another program that answers like a Memcached without any place left. */
final readonly class FullMemcached
{
    /**
     * @param resource $program
     * @param resource $output
     */
    private function __construct(private mixed $program, private mixed $output) {}

    public static function at(string $address): self
    {
        $command = [PHP_BINARY, __DIR__ . '/full-memcached.php'];
        $program = proc_open($command, [1 => ['pipe', 'w']], $pipes, null, ['ADDRESS' => $address]);
        $output = $pipes[1] ?? null;

        if ($program === false || !is_resource($output) || fgets($output) === false) {
            throw new RuntimeException('No program answers like Memcached.');
        }

        return new self($program, $output);
    }

    /** @return string what it did next, or an empty text after two seconds */
    public function didNext(): string
    {
        stream_set_blocking($this->output, enable: false);
        $end = hrtime(true) + 2_000_000_000;

        do {
            usleep(10_000);
            $said = fgets($this->output);
        } while ($said === false && hrtime(true) < $end);

        proc_terminate($this->program);

        return trim((string) $said);
    }
}
