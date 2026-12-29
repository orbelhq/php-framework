<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use RuntimeException;

/** @internal */
final readonly class Process
{
    private const string NOTHING = '/dev/null';

    /**
     * @param string $source where a person finds it
     * @param array<string, string> $environment what the list of the programs must not show
     */
    public function __construct(private string $name, private string $source, private array $environment = []) {}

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

        if (proc_close($process) !== 0) {
            rewind($errors);

            throw new RuntimeException("{$this->name} refused: " . trim((string) stream_get_contents($errors)));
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
