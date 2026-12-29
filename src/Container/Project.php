<?php

declare(strict_types=1);

namespace Orbel\Container;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;

/** @internal */
final readonly class Project
{
    public function __construct(public string $root) {}

    /** @return list<Route> none in a new project */
    public function routes(): array
    {
        if (!is_dir("{$this->root}/src")) {
            throw new LogicException("{$this->root} has no folder src. Start from the root of a project (L23).");
        }

        $files = glob("{$this->root}/src/*/Api/*Routes.php");

        return $files === false ? [] : array_merge(...array_map(self::read(...), $files));
    }

    /** @return non-empty-list<Route> */
    private static function read(string $file): array
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }
}
