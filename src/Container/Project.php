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

    /** @return non-empty-list<Route> */
    public function routes(): array
    {
        $files = glob("{$this->root}/src/*/Api/*Routes.php");

        if ($files === false || $files === []) {
            throw new LogicException(
                "{$this->root} has no file src/<Domain>/Api/<Name>Routes.php. "
                . 'Start the program from the root of a project (E1).',
            );
        }

        return array_merge(...array_map(self::read(...), $files));
    }

    /** @return non-empty-list<Route> */
    private static function read(string $file): array
    {
        return RouteCollector::in(static fn(): mixed => require $file, $file);
    }
}
