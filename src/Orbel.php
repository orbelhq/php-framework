<?php

declare(strict_types=1);

namespace Orbel;

use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Composition\ProjectServers;
use Orbel\Config\CoreSettings;
use Orbel\Console\Commands;
use Orbel\Observability\Log;
use Orbel\Observability\Metrics\StartStep;
use Orbel\Observability\Metrics\Steps;

final class Orbel
{
    public static function serve(string $root): void
    {
        $start = Steps::ofAStart();
        $settings = new CoreSettings(getenv());
        Log::start($settings->observation->logger());

        $start->enter(StartStep::Settings);
        ProjectServers::checkSettings($settings);

        $start->enter(StartStep::Discovery);
        $project = new CompositionRoot($settings, new ProjectFolder($root));

        // The Caddyfile gives a name to each thread that does not answer for the API.
        match ($_SERVER['THREAD'] ?? '') {
            'metrics' => $project->servers->ofTheMetrics()->runInSilence(),
            'busy' => $project->servers->ofTheRequestsThatWaitedTooLong()->runInSilence(),
            'exports' => $project->servers->ofTheExports()->runInSilence(),
            default => self::serveTheApi($project, $start),
        };

        $project->exports->sender->sendTheRest();
    }

    private static function serveTheApi(CompositionRoot $project, Steps $start): void
    {
        $server = $project->server($start);

        $start->enter(StartStep::Listen);
        $server->run($start);
    }

    /** @return int the exit code */
    public static function command(string $root): int
    {
        // The command `orbel` reads what a word writes: a warning of PHP would break the list of the routes.
        ini_set('display_errors', 'stderr');

        $arguments = $_SERVER['argv'] ?? null;
        $words = is_array($arguments) ? array_values(array_filter($arguments, is_string(...))) : [];

        $settings = new CoreSettings(getenv());
        $commands = CompositionRoot::commands($settings, new ProjectFolder($root));

        return new Commands($settings->observation->logger(...), $commands)->run(array_slice($words, 1));
    }
}
