<?php

declare(strict_types=1);

namespace Orbel\Console;

use Orbel\Persistence\Isolation;
use Orbel\Routing\Route;

/**
 * The route whose transaction an action keeps in the terminal.
 *
 * @internal
 */
final class ActionRoute
{
    /**
     * With several routes, the strictest one: the terminal must not decide on what another write is changing.
     *
     * @param list<Route> $routes
     */
    public static function of(string $action, array $routes): ?Route
    {
        $own = array_values(array_filter(
            $routes,
            static fn(Route $route): bool => ($route->action === $action && $route->actionMethod === 'run')
                || $route->feature?->otherwise()?->action === $action,
        ));
        $isStrict = static fn(Route $route): bool => $route->isolation === Isolation::Serializable;

        return array_find($own, $isStrict) ?? array_first($own);
    }
}
