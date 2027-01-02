<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Composition\Container\Container;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\Files\Files;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Security\Sessions;

/**
 * Builds the classes of a project, with what the core gives to them.
 *
 * @internal
 */
final readonly class ProjectContainer
{
    public function __construct(
        private ProjectFolder $project,
        private ProjectObjects $objects,
        private ProjectStores $stores,
        private ProjectSessions $sessions,
    ) {}

    /** @return Closure(class-string): object */
    public function building(Mappings $mappings): Closure
    {
        $bindings = $this->objects->bindings();
        $objects = $this->objects->by($mappings);
        $ofTheCache = new Container($this->project, $objects, bindings: $bindings)->get(...);
        $objects += $this->objects->ofTheCache($ofTheCache);
        $build = new Container($this->project, $objects, bindings: $bindings)->get(...);
        $forAnAction = [
            Files::class => $this->stores->actionFiles->of(...),
            Sessions::class => $this->sessions->sessionsFor(...),
        ];

        $inner = [...$this->objects->inner($mappings), ...$this->sessions->secondProofAction($build)];
        $ofPackages = $this->objects->ofPackages([...$objects, ...$inner], $build);
        $received = array_intersect_key($ofPackages, array_flip($this->objects->receivedFromPackages()));

        return new Container(
            $this->project,
            [...$objects, ...$received],
            $forAnAction,
            [...$inner, ...array_diff_key($ofPackages, $received)],
            $bindings,
        )->get(...);
    }
}
