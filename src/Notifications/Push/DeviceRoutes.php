<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;

/** @internal */
final class DeviceRoutes
{
    /**
     * @param list<Route> $routes the ones of a project that sends pushes
     * @return list<Route> with the one where a user registers a device
     */
    public static function addTo(array $routes): array
    {
        return [...$routes, ...RouteCollector::in(static function (): void {
            Route::post('/v1/devices', RegisterDevice::class, 204)->header('Authorization', 'authorization');
        }, self::class)->routes];
    }
}
