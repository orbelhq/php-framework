<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\BusyServer;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Features\FeatureState;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\Router;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\Mistakes;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BusyServerTest extends TestCase
{
    /** It reads nothing, because the database is often what keeps the threads busy. */
    #[TestWith(['HEAD', '/v1/broken-books', '/v1/broken-books'])]
    #[TestWith(['POST', '/v1/broken-books', ''])]
    #[TestWith(['GET', '/v1/nowhere', ''])]
    public function testNamesTheRouteWithoutTheDatabase(string $method, string $path, string $route): void
    {
        $routes = RouteCollector::in(
            static fn(): Route => Route::get('/v1/broken-books', Mistakes::class, 'broken')->public(),
            'The test',
        )->routes;
        $features = new Features(TestDatabase::unreachable()->readSide, FeatureState::off());
        $steps = Steps::ofARequest();
        $request = new Request($method, $path, [], IncomingBody::of(''), '203.0.113.7');

        $answer = new BusyServer(new Router($routes, $features))->refuse($request, $steps);

        self::assertSame([503, 'busy', $route], [$answer->status, $answer->errorCode, $steps->route]);
    }
}
