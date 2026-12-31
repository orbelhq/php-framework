<?php

declare(strict_types=1);

namespace Orbel\ApiKeys;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;

/** @internal */
final class ApiKeyRoutes
{
    private const string PATH = '/v1/api-keys';

    /**
     * @param list<Route> $routes the ones of a project
     * @return list<Route> with the ones of the core, as soon as one of them accepts a key
     */
    public static function addTo(array $routes): array
    {
        $programs = array_merge(...array_column($routes, 'programs'));
        $unknown = array_find($programs, static fn(string $program): bool => $program !== ApiKeys::class);

        if ($unknown !== null) {
            throw new LogicException("The core does not know the callers of {$unknown}. Write ApiKeys::class (J7).");
        }

        return self::areNeededBy($routes) ? [...$routes, ...self::ofTheCore()] : $routes;
    }

    /** @param list<Route> $routes the ones of a project */
    public static function areNeededBy(array $routes): bool
    {
        return array_any($routes, static fn(Route $route): bool => $route->programs !== []);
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
