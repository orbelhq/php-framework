<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Database\Migrator;
use Orbel\Foundation\Application;
use Override;

/**
 * `orbel migrate status`: lists the SQL files of `database/migrations`, applied or pending.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class MigrateStatusCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'migrate status';
    }

    #[Override]
    public function description(): string
    {
        return 'List the SQL files of database/migrations, applied or pending';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $status = Application::open($this->basePath)->service(Migrator::class)->status();
        $names = array_keys($status);

        if ($arguments->json()) {
            $entry = static fn(string $name, ?string $time): array => ['name' => $name, 'applied_at' => $time];
            $output->json(['migrations' => array_map($entry, $names, $status)]);

            return 0;
        }

        $row = static fn(string $name, ?string $time): array => [$name, $time ?? 'pending'];
        $output->table($status === [] ? [['No migration in database/migrations.']] : array_map($row, $names, $status));

        return 0;
    }
}
