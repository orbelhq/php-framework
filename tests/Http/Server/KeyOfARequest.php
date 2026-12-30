<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\IdempotencyKey;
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
        $request = new Request('POST', $path, ['idempotency-key' => $key], static fn(): string => '');

        return IdempotencyKey::of($request, new Caller(new MovingClock()->now()), $route)
            ?? throw new RuntimeException('No key.');
    }
}
