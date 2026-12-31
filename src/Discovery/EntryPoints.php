<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use LogicException;
use Orbel\Jobs\DeclaredJob;
use Orbel\Jobs\JobCollector;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Schedule;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteFile;

/**
 * What the files of `src/<Domain>/EntryPoints` declare: they only hold instructions, so the start runs them.
 *
 * @internal
 */
final readonly class EntryPoints
{
    private SourceFiles $sources;

    public function __construct(string $root)
    {
        $this->sources = new SourceFiles($root);

        if (!is_dir($this->sources->folder)) {
            throw new LogicException("{$root} has no folder src. Start from the root of a project (L23).");
        }
    }

    /** @return list<RouteFile> none in a project that has just been created */
    public function routeFiles(): array
    {
        return array_map(self::routesOf(...), $this->filesNamed('Routes.php'));
    }

    /** The project that writes to nobody has no such file. */
    public function channels(): DeclaredChannels
    {
        $file = "{$this->sources->folder}Notifications/Infrastructure/Channels.php";

        return is_file($file)
            ? DeclaredChannels::in(static fn(): mixed => require $file)
            : new DeclaredChannels();
    }

    /** @return list<Listen> */
    public function listeners(): array
    {
        return $this->jobsIn('Listeners.php', Listen::class);
    }

    /** @return list<Schedule> */
    public function schedules(): array
    {
        return $this->jobsIn('Schedules.php', Schedule::class);
    }

    /**
     * @template T of DeclaredJob
     * @param class-string<T> $kind
     * @return list<T>
     */
    private function jobsIn(string $end, string $kind): array
    {
        $jobs = [];

        foreach ($this->filesNamed($end) as $file) {
            array_push($jobs, ...JobCollector::only($kind, $this->jobsOf($file), $file));
        }

        return $jobs;
    }

    /** @return list<string> */
    private function filesNamed(string $end): array
    {
        $files = $this->sources->ofLayer('EntryPoints');

        return array_values(array_filter($files, static fn(string $file): bool => str_ends_with($file, $end)));
    }

    private static function routesOf(string $file): RouteFile
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }

    /** @return non-empty-list<DeclaredJob> */
    private function jobsOf(string $file): array
    {
        return JobCollector::in(static fn(): mixed => require $file, $file, $this->sources->domainOf($file));
    }
}
