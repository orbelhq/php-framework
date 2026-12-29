<?php

declare(strict_types=1);

namespace Orbel;

use Orbel\Config\Settings;
use Orbel\Console\Commands;
use Orbel\Container\CompositionRoot;
use Orbel\Container\Project;
use Orbel\Http\Proxies;
use Orbel\Http\Server;
use Orbel\Observability\Log;

final class Orbel
{
    public static function serve(string $root): void
    {
        $settings = new Settings(getenv());
        Log::start($settings->logger());

        $app = new CompositionRoot($settings, new Project($root))->app();

        new Server($app->handle(...), $settings->isLocal(), Proxies::at($settings->trustedProxies()))->run();
    }

    /** @return int the exit code */
    public static function command(string $root): int
    {
        $arguments = $_SERVER['argv'] ?? null;
        $words = is_array($arguments) ? array_values(array_filter($arguments, is_string(...))) : [];

        return new Commands(new Settings(getenv()), new Project($root))->run(array_slice($words, 1));
    }
}
