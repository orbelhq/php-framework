<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Exchange;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Exchange\BusyServer;
use Orbel\Observability\Metrics\Steps;
use Orbel\Routing\Matching\RouteTree;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Tests\Routing\Library\Mistakes;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BusyServerTest extends TestCase
{
    #[TestWith(['HEAD', '/v1/broken-books', '/v1/broken-books'])]
    #[TestWith(['POST', '/v1/broken-books', ''])]
    #[TestWith(['GET', '/v1/nowhere', ''])]
    public function testNamesTheRoute(string $method, string $path, string $route): void
    {
        $routes = RouteCollector::in(
            static fn(): Route => Route::get('/v1/broken-books', Mistakes::class, 'broken')->public(),
            'The test',
        )->routes;
        $steps = Steps::ofARequest();
        $request = new Request($method, $path, [], IncomingBody::of(''), '203.0.113.7');

        $answer = new BusyServer(new RouteTree($routes))->refuse($request, $steps);

        self::assertSame([503, 'busy', $route], [$answer->status, $answer->errorCode, $steps->route]);
    }
}
