<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Orbel\Foundation\Application;
use Override;
use RuntimeException;

/**
 * `orbel db reset`: erases the whole database, then applies the migrations again. It asks nothing, so that it does the
 * same in a script: `APP_ENV` alone, `production` by default, protects the database of a server.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class DbResetCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'db reset';
    }

    #[Override]
    public function description(): string
    {
        return 'Erase the whole database, then apply the migrations again; refused out of APP_ENV=local, development '
            . 'or testing';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $app = Application::open($this->basePath);

        if (!$app->env->isDevelopment()) {
            throw new RuntimeException(sprintf(
                'orbel db reset erases the whole database: it runs with APP_ENV=local, development or testing only, '
                    . 'not "%s".',
                $app->env->get('APP_ENV', 'production'),
            ));
        }

        $app->service(Database::class)->erase();
        $applied = $app->service(Migrator::class)->migrate();
        $files = $applied === [] ? 'Nothing to migrate.' : 'Applied: ' . implode(', ', $applied);
        $output->result($arguments, ['applied' => $applied], "Erased the database.\n" . $files);

        return 0;
    }
}
