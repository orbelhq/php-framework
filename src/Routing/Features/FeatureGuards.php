<?php

declare(strict_types=1);

namespace Orbel\Routing\Features;

use Closure;
use Orbel\Domain\ShortName;
use Orbel\Security\Guard;

/**
 * The guards of a project, by the name that `orbel feature` receives.
 *
 * @internal
 */
final readonly class FeatureGuards
{
    /**
     * @param list<class-string<Guard>> $classes
     * @param Closure(class-string): object $build
     */
    public function __construct(private array $classes, private Closure $build) {}

    /** @return ?Guard null when no guard, or more than one, has this name */
    public function named(string $name): ?Guard
    {
        $isIt = static fn(string $class): bool => ShortName::of($class) === $name;
        $found = array_values(array_filter($this->classes, $isIt));
        $guard = count($found) === 1 ? ($this->build)($found[0]) : null;

        return $guard instanceof Guard ? $guard : null;
    }
}
