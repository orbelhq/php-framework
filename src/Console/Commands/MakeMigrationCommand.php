<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Console\Stub;
use Orbel\Filesystem\Files;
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
        $name = self::migrationName($arguments);
        $file = sprintf('database/migrations/%04d_%s.sql', $this->nextNumber(), $name);
        $sql = sprintf("-- %s: applied once by orbel migrate, in a transaction.\n", $name);
        $output->files(
            $arguments,
            'Created',
            Stub::create($this->basePath, [$file => $sql]),
            'Write its SQL, then run orbel migrate.',
        );

        return 0;
    }

    private static function migrationName(Arguments $arguments): string
    {
        $name = $arguments->first() ?? '';

        return preg_match('/^[a-z][a-z0-9_]*\z/', $name) === 1
            ? $name
            : throw new InvalidArgumentException('Give a name in snake_case: orbel make:migration create_orders');
    }

    /**
     * The number after the highest one of database/migrations, 1 for the first.
     */
    private function nextNumber(): int
    {
        $files = Files::matching($this->basePath . '/database/migrations/*.sql');
        $numbers = array_map(static fn(string $file): int => (int) basename($file), $files);

        return max([0, ...$numbers]) + 1;
    }
}
