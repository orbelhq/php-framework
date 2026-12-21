<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;
use Override;

/**
 * `orbel up`, `down` and `logs`: the project's Docker services, through `docker compose`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ComposeCommand implements Command
{
    private const array DESCRIPTIONS = [
        'up' => 'Start the API and its services with Docker (docker compose up)',
        'down' => 'Stop and remove the Docker services of the project (docker compose down)',
        'logs' => 'Show the logs of the Docker services, such as orbel logs -f api (docker compose logs)',
    ];

    /**
     * @param 'up'|'down'|'logs' $action
     */
    public function __construct(private ProcessRunner $runner, private string $action) {}

    #[Override]
    public function name(): string
    {
        return $this->action;
    }

    #[Override]
    public function description(): string
    {
        return self::DESCRIPTIONS[$this->action];
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $options = array_map(
            static fn(string $name, string|bool $value): string => '--' . $name . ($value === true ? '' : '=' . $value),
            array_keys($arguments->options),
            $arguments->options,
        );

        return $this->runner->stream(['docker', 'compose', $this->action, ...$options, ...$arguments->positional]);
    }
}
