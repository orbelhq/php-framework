<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use RuntimeException;

/** @internal */
final readonly class Process
{
    private const string NOTHING = '/dev/null';

    /** A copy that takes longer cannot be brought back in 4 hours either (G9), or its server no longer answers. */
    private const int SECONDS_TO_FINISH = 14_400;

    private const int MICROSECONDS_BETWEEN_TWO_LOOKS = 20_000;

    /**
     * @param string $source where a person finds it
     * @param array<string, string> $environment what the list of the programs must not show
     */
    public function __construct(
        private string $name,
        private string $source,
        private array $environment = [],
        private ?int $secondsToFinish = self::SECONDS_TO_FINISH,
    ) {}

    /** For a tool that a person watches. */
    public function withoutLimit(): self
    {
        return new self($this->name, $this->source, $this->environment, null);
    }

    /** @param list<string> $arguments */
    public function run(array $arguments, string $input = self::NOTHING): void
    {
        $this->find();
        $errors = tmpfile();
        $process = $errors === false ? false : proc_open(
            [$this->name, ...$arguments],
            [['file', $input, 'r'], ['file', self::NOTHING, 'w'], $errors],
            $pipes,
            env_vars: [...getenv(), ...$this->environment],
        );

        if ($errors === false || $process === false) {
            throw new RuntimeException("{$this->name} does not start.");
        }

        $this->waitFor($process);

        if (proc_close($process) !== 0) {
            rewind($errors);

            throw new RuntimeException("{$this->name} refused: " . trim((string) stream_get_contents($errors)));
        }
    }

    /** @param resource $process */
    private function waitFor($process): void
    {
        $start = hrtime(true);

        while (proc_get_status($process)['running']) {
            $seconds = intdiv(hrtime(true) - $start, 1_000_000_000);

            if ($this->secondsToFinish !== null && $seconds >= $this->secondsToFinish) {
                proc_terminate($process, SIGKILL);

                throw new RuntimeException("{$this->name} did not finish in {$this->secondsToFinish} seconds.");
            }

            usleep(self::MICROSECONDS_BETWEEN_TWO_LOOKS);
        }
    }

    private function find(): void
    {
        $folders = explode(PATH_SEPARATOR, (string) getenv('PATH'));

        if (!array_any($folders, fn(string $folder): bool => is_executable("{$folder}/{$this->name}"))) {
            throw new RuntimeException("{$this->name} is not on this machine. Install {$this->source} (G5).");
        }
    }
}
