<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Override;

/**
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MigrateStatusCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'migrate:status';
    }

    #[Override]
    public function description(): string
    {
        return 'List the SQL files of database/migrations, applied or pending';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $database = Database::fromEnv(Env::load($this->basePath . '/.env'));
        $status = new Migrator($database, $this->basePath . '/database/migrations')->status();

        if ($arguments->json()) {
            $output->json(['migrations' => array_map(
                static fn(string $name, ?string $appliedAt): array => ['name' => $name, 'applied_at' => $appliedAt],
                array_keys($status),
                $status,
            )]);

            return 0;
        }

        if ($status === []) {
            $output->line('No migration in database/migrations.');

            return 0;
        }

        $output->table(array_map(
            static fn(string $name, ?string $appliedAt): array => [
                $appliedAt === null ? 'Pending' : 'Applied',
                $name,
                $appliedAt ?? '',
            ],
            array_keys($status),
            $status,
        ));

        return 0;
    }
}
