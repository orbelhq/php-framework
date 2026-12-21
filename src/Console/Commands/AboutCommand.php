<?php

declare(strict_types=1);

namespace Orbel\Console\Commands;

use Orbel\Config\Config;
use Orbel\Config\Env;
use Orbel\Console\Arguments;
use Orbel\Console\Command;
use Orbel\Console\Output;
use Orbel\Foundation\Application;
use Orbel\Foundation\AppLoader;
use Override;

/**
 * `orbel about`: the versions and settings of the project, to check an environment or report a bug.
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
        return 'Show the versions and settings of the project';
    }

    #[Override]
    public function run(Arguments $arguments, Output $output): int
    {
        $about = $this->about();

        if ($arguments->json()) {
            $output->json($about);

            return 0;
        }

        $output->table(array_map(self::row(...), array_keys($about), $about));

        return 0;
    }

    /**
     * @return array<string, string|int|bool>
     */
    private function about(): array
    {
        $app = new AppLoader($this->basePath)->load();
        $config = $app->container->make(Config::class);
        $env = $app->container->make(Env::class);

        return [
            'orbel' => Application::VERSION,
            'php' => PHP_VERSION,
            'environment' => $config->string('app.env', 'production'),
            'debug' => $config->bool('app.debug'),
            'database' => $env->get('DB_CONNECTION', 'sqlite'),
            'routes' => count($app->router->routes),
        ];
    }

    /**
     * @return list<string>
     */
    private static function row(string $name, string|int|bool $value): array
    {
        return [$name, is_bool($value) ? self::yesOrNo($value) : (string) $value];
    }

    private static function yesOrNo(bool $value): string
    {
        return $value ? 'yes' : 'no';
    }
}
