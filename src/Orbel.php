<?php

declare(strict_types=1);

namespace Orbel;

use Orbel\Config\Settings;
use Orbel\Console\Commands;
use Orbel\Discovery\ProjectFolder;
use Orbel\Observability\Log;

final class Orbel
{
    public static function serve(string $root): void
    {
        $settings = new Settings(getenv());
        Log::start($settings->logger());

        new CompositionRoot($settings, new ProjectFolder($root))->server()->run();
    }

    /** @return int the exit code */
    public static function command(string $root): int
    {
        $arguments = $_SERVER['argv'] ?? null;
        $words = is_array($arguments) ? array_values(array_filter($arguments, is_string(...))) : [];

        $settings = new Settings(getenv());
        $commands = CompositionRoot::commands($settings, new ProjectFolder($root));

        return new Commands($settings->logger(...), $commands)->run(array_slice($words, 1));
    }
}
