<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;
use Orbel\Security\NewSession;
use Orbel\Security\Session\EndSession;
use Orbel\Security\Session\ListSessions;
use Orbel\Security\Session\SignOut;

/** @internal */
final class SessionRoutes
{
    /** @param list<Route> $routes */
    public static function isSignInAmong(array $routes): bool
    {
        return array_any(
            $routes,
            static fn(Route $route): bool => in_array(NewSession::class, $route->call()?->shown() ?? [], true),
        );
    }

    /**
     * @param list<Route> $routes the ones of a project whose actions open sessions
     * @return list<Route> with the ones of the core
     */
    public static function addTo(array $routes): array
    {
        return [...$routes, ...RouteCollector::in(static function (): void {
            Route::get('/v1/sessions', ListSessions::class)->header('Authorization', 'authorization');
            Route::delete(NewSession::LOCATION, SignOut::class)
                ->header('Authorization', 'authorization')
                ->withoutIfMatch();
            Route::delete('/v1/sessions/{sessionId}', EndSession::class)->withoutIfMatch();
        }, self::class)->routes];
    }

    /**
     * @param list<Route> $routes the ones of a project where nobody can sign in
     * @return list<Route> the same ones
     */
    public static function refuseUnreachable(array $routes): array
    {
        $closed = array_find($routes, static fn(Route $route): bool => !$route->isPublic);

        if ($closed !== null) {
            throw new LogicException(
                "{$closed->method} {$closed->path} is for a signed in user, and nobody can sign in. "
                . 'Write ->public() on this route, or run: orbel add auth (J22).',
            );
        }

        return $routes;
    }
}
