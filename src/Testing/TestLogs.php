<?php

declare(strict_types=1);

namespace Orbel\Testing;

use Orbel\Observability\Logging\Output;
use RuntimeException;

/**
 * What the program writes during a test.
 *
 * @internal
 */
final class TestLogs
{
    /** PHPUnit builds the extension, a test its own project: nothing else joins them. */
    private static ?self $kept = null;

    /** @param resource $lines */
    private function __construct(private readonly mixed $lines) {}

    public static function keep(): self
    {
        $lines = fopen('php://temp', 'w+');

        return self::$kept = new self($lines !== false ? $lines : throw new RuntimeException('No place for the logs.'));
    }

    public static function output(): Output
    {
        return self::$kept === null ? Output::standard() : new Output(self::$kept->lines);
    }

    public static function level(): string
    {
        return self::$kept === null ? 'error' : 'info';
    }

    public function text(): string
    {
        return (string) stream_get_contents($this->lines, offset: 0);
    }

    public function erase(): void
    {
        ftruncate($this->lines, 0);
        rewind($this->lines);
    }

    public function stop(): void
    {
        self::$kept = null;
    }
}
