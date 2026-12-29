<?php

declare(strict_types=1);

namespace Orbel;

use Orbel\Config\Settings;
use Orbel\Console\Commands;
use Orbel\Container\Project;
use Orbel\Http\Server;
use Orbel\Observability\Log;
use Orbel\Observability\Logger;
use Orbel\Observability\Output;
use Orbel\Routing\App;
use Orbel\Routing\Router;

final class Orbel
{
    public static function serve(string $root): void
    {
        $settings = new Settings(getenv());
        $output = Output::standard();
        Log::start(new Logger($output, $settings->resource(), $settings->logLevel(), $settings->hiddenFields()));

        $app = new App(new Router(new Project($root)->routes(), $settings->isLocal()));

        new Server($app->handle(...), $settings->isLocal())->run();
    }

    /** @return int the exit code */
    public static function command(string $root): int
    {
        $arguments = $_SERVER['argv'] ?? null;
        $word = is_array($arguments) ? $arguments[1] ?? null : null;

        return new Commands(new Settings(getenv()), new Project($root))->run(is_string($word) ? $word : '');
    }
}
