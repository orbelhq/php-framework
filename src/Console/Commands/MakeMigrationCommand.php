<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Override;

/**
 * `orbel make:migration create_orders`: the next numbered SQL file of `database/migrations/`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeMigrationCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make:migration';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the next SQL file of database/migrations: orbel make:migration create_orders';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Give a name in snake_case: orbel make:migration create_orders');
        }

        $directory = $this->basePath . '/database/migrations';
        $files = glob($directory . '/*.sql');
        $numbers = array_map(static fn(string $file): int => (int) basename($file), $files === false ? [] : $files);
        $file = sprintf('database/migrations/%04d_%s.sql', max([0, ...$numbers]) + 1, $name);

        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        $sql = sprintf("-- %s: applied once by orbel migrate, in a transaction.\n", $name);
        file_put_contents($this->basePath . '/' . $file, $sql);
        $next = 'Write its SQL, then run orbel migrate.';
        $output->result($arguments, ['files' => [$file], 'next' => $next], 'Created: ' . $file . PHP_EOL . $next);

        return 0;
    }
}
