<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Database\Database;
use Orbel\Database\Dialect;
use Orbel\Foundation\Application;
use Orbel\Foundation\Version;
use Override;

/**
 * `orbel about`: the versions and the settings of the project, to check an environment or report a bug.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class AboutCommand implements Command
{
    public function __construct(private string $basePath) {}

    #[Override]
    public function name(): string
    {
        return 'about';
    }

    #[Override]
    public function description(): string
    {
        return 'Show the versions and the settings of the project';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $app = Application::open($this->basePath);
        $about = [
            'orbel' => Version::ofCore(),
            'php' => PHP_VERSION,
            'environment' => $app->env->get('APP_ENV', 'production'),
            'debug' => $app->isDebug,
            'database' => self::databaseOf($app),
            'routes' => count($app->router->endpoints),
        ];

        if ($arguments->json()) {
            $output->json($about);

            return 0;
        }

        $texts = array_replace(array_map(strval(...), $about), ['debug' => $app->isDebug ? 'yes' : 'no']);
        $output->table(array_map(null, array_keys($texts), array_values($texts)));

        return 0;
    }

    /**
     * The name of the database as a `DATABASE_URL` starts with it, where PDO says `pgsql`.
     */
    private static function databaseOf(Application $app): string
    {
        $dialect = $app->container->make(Database::class)->dialect();

        return $dialect === Dialect::Postgres ? 'postgres' : $dialect->value;
    }
}
