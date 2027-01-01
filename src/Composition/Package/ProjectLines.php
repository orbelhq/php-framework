<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Config\Settings;
use Orbel\Routing\Route;

/**
 * What a project writes, where a package looks for its own lines.
 *
 * @internal
 */
final readonly class ProjectLines
{
    /**
     * @param list<DeclaredFile> $files the ones of `EntryPoints`
     * @param list<Route> $routes
     */
    public function __construct(private array $files, private array $routes, public Settings $settings) {}

    /**
     * @param class-string<Package> $package
     * @return list<DeclaredFile>
     */
    public function filesOf(string $package): array
    {
        return array_values(array_filter(
            $this->files,
            static fn(DeclaredFile $file): bool => Packages::isOf($package, $file->name),
        ));
    }

    /** @param list<class-string> $actions */
    public function hasRouteTo(array $actions): bool
    {
        return array_any($this->routes, static fn(Route $route): bool => in_array($route->action, $actions, true));
    }

    public function hasTool(): bool
    {
        return array_any($this->routes, static fn(Route $route): bool => $route->tool !== null);
    }
}
