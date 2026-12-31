<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Http\Server\Limits\RateLimiter;
use Orbel\Http\Server\RequestScope;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\Limits\Counters;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use RuntimeException;

/** A request that the route of the books received. */
final class BookRequest
{
    /** @param class-string $accepted */
    public static function at(string $accepted, Request $request, TestDatabase $database): RequestScope
    {
        $route = RouteCollector::in(
            static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
                ->accepts($accepted)
                ->header('X-Shop', 'shop'),
            'The test',
        )->routes[0] ?? throw new RuntimeException('No route.');
        $limiter = new RateLimiter(Counters::inDatabase($database->transaction), $database->transaction, 600, 100);

        return new RequestScope(
            $request,
            new RouteMatch($route, isOpen: true, values: []),
            $limiter->forRequest($route),
            Steps::ofARequest(),
        );
    }
}
