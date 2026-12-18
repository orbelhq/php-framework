<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\ProcessRunner;

final readonly class NewCommand implements Command
{
    public function __construct(private ProcessRunner $runner) {}

    public function name(): string
    {
        return 'new';
    }

    public function description(): string
    {
        return 'Create a new Orbel API project: orbel new my-api';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $directory = $arguments->first();

        if ($directory === null || preg_match('/^[A-Za-z0-9._-]+$/', $directory) !== 1) {
            throw new InvalidArgumentException('Give a folder name: orbel new my-api');
        }

        return $this->runner->stream(['composer', 'create-project', 'orbel/php', $directory]);
    }
}
