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
 * `orbel migrate`: applies the new SQL files of `database/migrations`.
 *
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
        $applied = Application::open($this->basePath)->service(Migrator::class)->migrate();
        $text = $applied === [] ? 'Nothing to migrate.' : 'Applied: ' . implode(', ', $applied);
        $output->result($arguments, ['applied' => $applied], $text);

        return 0;
    }
}
