<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Mail;

use RuntimeException;

/** A program that runs next to the test. */
final readonly class Program
{
    /**
     * @param resource $process PHP closes the output when nothing holds it
     * @param resource $output
     */
    private function __construct(private mixed $process, private mixed $output) {}

    /**
     * @param list<string> $arguments
     * @param array<string, string> $settings
     */
    public static function start(array $arguments, array $settings): self
    {
        $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w']], $pipes, null, $settings);
        $process !== false || throw new RuntimeException('The program does not start.');

        return new self($process, $pipes[1] ?? throw new RuntimeException('The program has no output.'));
    }

    public function line(): string
    {
        return trim((string) fgets($this->output));
    }

    /** @return string what it still says until its end */
    public function rest(): string
    {
        $said = (string) stream_get_contents($this->output);
        proc_close($this->process);

        return $said;
    }
}
