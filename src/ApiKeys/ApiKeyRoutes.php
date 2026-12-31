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

    private const array KNOWN = [ApiKeys::class, SignedRequests::class];

    /**
     * @param list<Route> $routes the ones of a project
     * @return list<Route> with the ones of the core, as soon as one of them accepts a key
     */
    public static function addTo(array $routes): array
    {
        $programs = array_merge(...array_column($routes, 'programs'));
        $unknown = array_find(
            $programs,
            static fn(string $program): bool => !in_array($program, self::KNOWN, true),
        );

        if ($unknown !== null) {
            throw new LogicException(
                "The core does not know the callers of {$unknown}. "
                . 'Write ApiKeys::class or SignedRequests::class (J7).',
            );
        }

        array_walk($routes, self::refuseTwoWays(...));

        return self::areNeededBy($routes) ? [...$routes, ...self::ofTheCore()] : $routes;
    }

    /** A simple key would open a route that asks for a signature. */
    private static function refuseTwoWays(Route $route): void
    {
        if (self::acceptSignedRequests([$route]) && array_unique($route->programs) !== [SignedRequests::class]) {
            throw new LogicException(
                "{$route->method} {$route->path}: a program signs its requests, or sends a key. "
                . 'Keep one ->accepts() (J57).',
            );
        }
    }

    /** @param list<Route> $routes the ones of a project */
    public static function areNeededBy(array $routes): bool
    {
        return array_any($routes, static fn(Route $route): bool => $route->programs !== []);
    }

    /** @param list<Route> $routes the ones of a project */
    public static function acceptSignedRequests(array $routes): bool
    {
        return in_array(SignedRequests::class, array_merge(...array_column($routes, 'programs')), true);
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
