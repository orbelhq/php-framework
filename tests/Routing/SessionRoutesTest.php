<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\SessionRoutes;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\TestCase;

final class SessionRoutesTest extends TestCase
{
    public function testAddsTheAddressesOfTheCore(): void
    {
        self::assertSame(
            ['GET /v1/sessions', 'DELETE /v1/sessions/current', 'DELETE /v1/sessions/{sessionId}'],
            array_map(static fn(Route $one): string => "{$one->method} {$one->path}", SessionRoutes::addTo([])),
        );
    }

    public function testAcceptsPublicRoutesWhenNobodySignsIn(): void
    {
        $routes = RouteCollector::in(static fn() => self::removeBook()->public(), 'The test')->routes;

        self::assertSame($routes, SessionRoutes::refuseUnreachable($routes));
    }

    public function testNamesTheRouteThatNobodyCanCall(): void
    {
        $routes = RouteCollector::in(self::removeBook(...), 'The test')->routes;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DELETE /v1/books/{bookId} is for a signed in user');

        SessionRoutes::refuseUnreachable($routes);
    }

    private static function removeBook(): Route
    {
        return Route::delete('/v1/books/{bookId}', RemoveBook::class);
    }
}
