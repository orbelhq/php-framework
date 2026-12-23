<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Migrations;
use Orbel\Console\Output;
use Orbel\Console\ProjectFiles;
use Override;

/**
 * `orbel make migration`: the next numbered SQL file of `database/migrations`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeMigrationCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make migration';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the next SQL file of database/migrations: orbel make migration create_orders';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[a-z][a-z0-9_]*\z/', $name) !== 1) {
            throw new InvalidArgumentException('Give a name in snake_case: orbel make migration create_orders');
        }

        $file = Migrations::next($this->basePath, $name);
        $sql = sprintf("-- %s: applied once by orbel migrate, in a transaction.\n", $name);
        $files = ProjectFiles::create($this->basePath, [$file => $sql]);
        $output->files($arguments, $files, 'Write its SQL, then run orbel migrate.');

        return 0;
    }
}
