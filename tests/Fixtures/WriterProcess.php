<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use RuntimeException;

/**
 * A process of {@see Writers}, and what it prints.
 */
final readonly class WriterProcess
{
    /** @var resource */
    private mixed $process;

    /** @var resource */
    private mixed $input;

    /** @var resource */
    private mixed $output;

    /**
     * @param list<string> $command
     */
    public function __construct(array $command)
    {
        $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $pipes);

        if ($process === false) {
            throw new RuntimeException('The process did not start.');
        }

        $this->process = $process;
        [$this->input, $this->output] = $pipes;
    }

    /**
     * Sends a line, which the process waits for with `fgets(STDIN)`.
     */
    public function tell(string $line): void
    {
        fwrite($this->input, $line . "\n");
    }

    /**
     * Waits for the next line that the process prints.
     */
    public function line(): string
    {
        return trim((string) fgets($this->output));
    }

    /**
     * Waits for the end of the process, and gives the rest of what it printed.
     */
    public function rest(): string
    {
        $printed = (string) stream_get_contents($this->output);

        return proc_close($this->process) === 0 ? $printed : throw new RuntimeException('The process failed.');
    }

    /**
     * Ends the process at once, as a crash does.
     */
    public function kill(): void
    {
        proc_terminate($this->process, 9);
        proc_close($this->process);
    }
}
