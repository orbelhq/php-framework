<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Server\Endpoints;
use Orbel\Http\Server\Middlewares;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Routing\Library\AddBook;
use Orbel\Tests\Routing\Library\AddDraft;
use Orbel\Tests\Routing\Library\RemoveBook;
use PHPUnit\Framework\TestCase;

final class EndpointsTest extends TestCase
{
    public function testBuildsTheActionsOfEachRouteBeforeTheFirstRequest(): void
    {
        $built = [];
        $routes = RouteCollector::in(static fn(): array => [
            Route::post('/v1/books', AddBook::class)->feature('sales', otherwise: AddDraft::class),
            Route::delete('/v1/books/{bookId}', RemoveBook::class),
        ], 'The test')->routes;

        $build = static function (string $action) use (&$built): object {
            $built[] = $action;

            return new $action();
        };

        new Endpoints($routes, $build, Middlewares::of([], $build));

        self::assertSame([AddBook::class, AddDraft::class, RemoveBook::class], $built);
    }
}
