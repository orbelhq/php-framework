<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;

/**
 * `orbel up`, `down` and `logs`: the project's Docker services, through `docker compose`.
 */
final readonly class ComposeCommand implements Command
{
    private const DESCRIPTIONS = [
        'up' => 'Start the API and its documentation with Docker (docker compose up)',
        'down' => 'Stop and remove the Docker services of the project (docker compose down)',
        'logs' => 'Show the logs of the Docker services, such as orbel logs -f api (docker compose logs)',
    ];

    /**
     * @param 'up'|'down'|'logs' $action
     */
    public function __construct(private ProcessRunner $runner, private string $action) {}

    public function name(): string
    {
        return $this->action;
    }

    public function description(): string
    {
        return self::DESCRIPTIONS[$this->action];
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $options = array_map(
            static fn(string $name, string|bool $value): string => $value === true ? '--' . $name : '--' . $name . '=' . $value,
            array_keys($arguments->options),
            $arguments->options,
        );

        return $this->runner->stream(['docker', 'compose', $this->action, ...$options, ...$arguments->positional]);
    }
}
