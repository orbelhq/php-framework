<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Migrations;
use Orbel\Console\Output;
use Orbel\Console\ProjectFiles;
use Orbel\Console\TableSql;
use Orbel\Console\UsageException;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Override;

/**
 * `orbel make migration`: the next numbered SQL file of `database/migrations`, empty but for `idempotency`, the table
 * that the `idempotent()` routes need.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MakeMigrationCommand implements Command
{
    /** The migration that Orbel writes whole. */
    private const string KEYS = 'idempotency';

    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'make migration';
    }

    #[Override]
    public function description(): string
    {
        return 'Create the next SQL file of database/migrations: create_orders, or idempotency for its table';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $name = $arguments->first() ?? '';

        if (preg_match('/^[a-z][a-z0-9_]*\z/', $name) !== 1) {
            throw new UsageException('Give a name in snake_case: orbel make migration create_orders');
        }

        [$name, $sql, $next] = $name === self::KEYS
            ? ['create_idempotency_keys', $this->keys(), 'Run orbel migrate.']
            : [$name, '', 'Write its SQL, then run orbel migrate.'];
        $file = Migrations::next($this->basePath, $name);
        $title = sprintf("-- %s: applied once by orbel migrate, in a transaction.\n", $name);
        $output->files($arguments, ProjectFiles::create($this->basePath, [$file => $title . $sql]), $next);

        return 0;
    }

    /**
     * The table of the `idempotent()` routes, in the words of the database of the project.
     */
    private function keys(): string
    {
        $dialect = Application::open($this->basePath)->container->make(Database::class)->dialect();

        return new TableSql($dialect)->idempotencyKeys();
    }
}
