<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;

/**
 * `orbel about`: the versions and settings of the project, to check an environment or report a bug.
 */
final readonly class AboutCommand implements Command
{
    public function __construct(private string $basePath) {}

    public function name(): string
    {
        return 'about';
    }

    public function description(): string
    {
        return 'Show the versions and settings of the project';
    }

    public function run(Arguments $arguments, Output $output): int
    {
        $env = Env::load($this->basePath . '/.env');
        $about = [
            'orbel' => Application::VERSION,
            'php' => PHP_VERSION,
            'environment' => $env->get('APP_ENV', 'production'),
            'debug' => $env->bool('APP_DEBUG'),
            'database' => $env->get('DB_CONNECTION', 'sqlite'),
            'routes' => count((new AppLoader($this->basePath))->load()->router()->routes()),
        ];

        if ($arguments->json()) {
            $output->json($about);

            return 0;
        }

        $output->table(array_map(
            static fn(string $name, string|int|bool $value): array => [$name, is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value],
            array_keys($about),
            $about,
        ));

        return 0;
    }
}
