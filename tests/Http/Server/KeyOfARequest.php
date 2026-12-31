<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Server\Idempotency\IdempotencyKey;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Routing\Library\AddBook;
use RuntimeException;

final readonly class KeyOfARequest
{
    public static function to(string $path, string $key): IdempotencyKey
    {
        $routes = static fn(): Route => Route::post($path, AddBook::class, 201);
        $route = RouteCollector::in($routes, 'The test')->routes[0] ?? throw new RuntimeException('No route.');

        return new IdempotencyKey($key, new Caller(new MovingClock()->now()), "POST {$path}", $route);
    }
}
