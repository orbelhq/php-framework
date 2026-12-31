<?php

declare(strict_types=1);

namespace Orbel\Container;

use Closure;
use Orbel\Discovery\ProjectFolder;
use Orbel\Discovery\ProjectObjects;
use Orbel\Discovery\ProjectSessions;
use Orbel\Discovery\ProjectStores;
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
        $objects = $this->objects->by($mappings);
        $objects += $this->objects->ofTheCache(new Container($this->project, $objects)->get(...));
        $build = new Container($this->project, $objects)->get(...);
        $forAnAction = [
            Files::class => $this->stores->actionFiles->of(...),
            Sessions::class => $this->sessions->sessionsFor(...),
        ];

        return new Container(
            $this->project,
            $this->objects->withPackages([...$objects, ...$this->sessions->secondProofAction($build)], $build),
            $forAnAction,
        )->get(...);
    }
}
