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
final readonly class MigrateCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'migrate';
    }

    #[Override]
    public function description(): string
    {
        return 'Apply the new SQL files of database/migrations';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $database = Database::fromEnv(Env::load($this->basePath . '/.env'));
        $applied = new Migrator($database, $this->basePath . '/database/migrations')->migrate();

        if ($arguments->json()) {
            $output->json(['applied' => $applied]);

            return 0;
        }

        $output->line($applied === [] ? 'Nothing to migrate.' : 'Applied: ' . implode(', ', $applied));

        return 0;
    }
}
