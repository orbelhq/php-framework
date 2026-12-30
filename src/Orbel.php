<?php

declare(strict_types=1);

namespace Orbel;

use Orbel\Config\Settings;
use Orbel\Console\Commands;
use Orbel\Discovery\ProjectFolder;
use Orbel\Observability\Log;
use Orbel\Observability\StartStep;
use Orbel\Observability\Steps;

final class Orbel
{
    public static function serve(string $root): void
    {
        $start = Steps::ofAStart();
        $settings = new Settings(getenv());
        Log::start($settings->logger());

        $start->enter(StartStep::Settings);
        CompositionRoot::checkSettings($settings);

        $start->enter(StartStep::Discovery);
        $project = new CompositionRoot($settings, new ProjectFolder($root));
        $server = $project->server($start);

        $start->enter(StartStep::Listen);
        $server->run($start);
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
