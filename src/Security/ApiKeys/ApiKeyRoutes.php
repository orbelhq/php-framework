<?php

declare(strict_types=1);

namespace Orbel\Security\ApiKeys;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;

/** @internal */
final class ApiKeyRoutes
{
    private const string PATH = '/v1/api-keys';

    private const array KNOWN = [ApiKeys::class, SignedRequests::class];

    /**
     * @param list<Route> $routes the ones of a project
     * @return list<Route> with the ones of the core, as soon as one of them accepts a key
     */
    public static function addTo(array $routes): array
    {
        return self::areNeededBy($routes) ? [...$routes, ...self::ofTheCore()] : $routes;
    }

    /**
     * A simple key would open a route that asks for a signature.
     *
     * @param list<Route> $routes the ones of a project
     */
    public static function refuseTwoWays(array $routes): void
    {
        $isUnclear = static fn(Route $route): bool => self::acceptSignedRequests([$route])
            && array_unique($route->programs) !== [SignedRequests::class];
        $unclear = array_find($routes, $isUnclear);

        if ($unclear !== null) {
            throw new LogicException(
                "{$unclear->method} {$unclear->path}: a program signs its requests, or sends another proof. "
                . 'Keep one ->accepts() (J57).',
            );
        }
    }

    /** @param list<Route> $routes the ones of a project */
    public static function areNeededBy(array $routes): bool
    {
        return array_intersect(array_merge(...array_column($routes, 'programs')), self::KNOWN) !== [];
    }

    /** @param list<Route> $routes the ones of a project */
    public static function acceptSignedRequests(array $routes): bool
    {
        return in_array(SignedRequests::class, array_merge(...array_column($routes, 'programs')), true);
    }

    /**
     * @param list<Route> $routes the ones of a project
     * @return list<class-string> the other ones, that the core does not know
     */
    public static function callersOfTheProject(array $routes): array
    {
        return array_values(array_unique(array_diff(array_merge(...array_column($routes, 'programs')), self::KNOWN)));
    }

    /** @return list<Route> */
    private static function ofTheCore(): array
    {
        return RouteCollector::in(static function (): void {
            Route::post(self::PATH, CreateApiKey::class, 201)
                ->header('Authorization', 'authorization')
                ->recentLogin();
            Route::get(self::PATH, ListApiKeys::class);
            Route::post(self::PATH . '/revoke-all', RevokeApiKeys::class, 204);
            Route::delete(self::PATH . '/{apiKeyId}', RevokeApiKey::class)->withoutIfMatch();
        }, self::class)->routes;
    }
}
