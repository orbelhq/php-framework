<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Override;

/**
 * `orbel db seed`: runs the seeds of the API, `->seeds(...)` in `bootstrap/routes.php`, on tables that exist.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class DbSeedCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'db seed';
    }

    #[Override]
    public function description(): string
    {
        return 'Add the rows of the seeds that bootstrap/routes.php names';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $counts = Application::open($this->basePath)->seed();
        $count = static fn(string $name, int $rows): string => sprintf('%s: %d', $name, $rows);
        $text = $counts === []
            ? "Nothing to seed: name a file of database/seeds in bootstrap/routes.php, ->seeds('users')."
            : 'Rows added: ' . implode(', ', array_map($count, array_keys($counts), $counts));
        $output->result($arguments, ['seeded' => (object) $counts], $text);

        return 0;
    }
}
