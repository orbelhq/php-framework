<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability;

use Orbel\Observability\Log;
use Orbel\Observability\Logging\Logger;
use Orbel\Observability\Logging\Output;
use RuntimeException;

final readonly class Reader
{
    /**
     * @param resource $reader
     * @param resource $writer
     */
    private function __construct(private mixed $reader, private mixed $writer) {}

    public static function open(): self
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $reader = $pair[0] ?? null;
        $writer = $pair[1] ?? null;

        if ($reader === null || $writer === null) {
            throw new RuntimeException('No pair of sockets.');
        }

        stream_set_blocking($reader, false);

        return new self($reader, $writer);
    }

    public static function ofTheLogs(): self
    {
        $reader = self::open();
        Log::start(new Logger($reader->output()));

        return $reader;
    }

    public function output(): Output
    {
        return new Output($this->writer);
    }

    public function close(): void
    {
        fclose($this->reader);
    }

    public function text(): string
    {
        return (string) stream_get_contents($this->reader);
    }

    /** @return list<array<mixed>> */
    public function lines(): array
    {
        $lines = explode("\n", $this->text());
        array_pop($lines);

        return array_map(
            static fn(string $line): array => (array) json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            $lines,
        );
    }
}
