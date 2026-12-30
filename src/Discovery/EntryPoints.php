<?php

declare(strict_types=1);

namespace Orbel\Discovery;

use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Jobs\ListenerCollector;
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

    /** @return list<Listen> */
    public function listeners(): array
    {
        return array_merge(...array_map($this->listenersOf(...), $this->filesNamed('Listeners.php')));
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

    /** @return non-empty-list<Listen> */
    private function listenersOf(string $file): array
    {
        return ListenerCollector::in(static fn(): mixed => require $file, $file, $this->sources->domainOf($file));
    }
}
