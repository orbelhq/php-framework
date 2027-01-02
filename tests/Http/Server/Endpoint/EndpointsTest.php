<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Closure;
use DateTimeImmutable;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Config\Settings;
use Orbel\Files\StoredFileReader;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Server\Endpoint\ActionRunner;
use Orbel\Http\Server\Endpoint\EndpointBuilder;
use Orbel\Http\Server\Endpoint\Endpoints;
use Orbel\Http\Server\Endpoint\RouteTime;
use Orbel\Http\Webhooks\ReceivedWebhooks;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Features\FeatureState;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteTransaction;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Features\Guards;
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

        $endpoints = self::building($build);

        new Endpoints($routes, $endpoints, $endpoints->middlewares([]), self::features());

        self::assertSame([AddBook::class, AddDraft::class, RemoveBook::class], $built);
    }

    public function testRefusesARouteThatWasNotThereAtTheStart(): void
    {
        $endpoints = self::building(static fn(string $action): object => new $action());
        $declare = static fn(): Route => Route::post('/v1/books', AddBook::class);
        $late = array_first(RouteCollector::in($declare, 'The test')->routes) ?? self::fail('No route.');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('This route was not there at the start.');

        new Endpoints([], $endpoints, $endpoints->middlewares([]), self::features())
            ->of(new RouteMatch($late, []), new Caller(new DateTimeImmutable()));
    }

    private static function features(): Features
    {
        return new Features(TestDatabase::unreachable()->readSide, FeatureState::off(), Guards::of());
    }

    /** @param Closure(class-string): object $build */
    private static function building(Closure $build): EndpointBuilder
    {
        $base = TestDatabase::empty('sqlite:');
        $transaction = new RouteTransaction($base->transaction, $base->readSide);

        return new EndpointBuilder(
            $build,
            new Settings([]),
            new ActionRunner($transaction, null, new RouteTime(new CallTime()), $base->actionFiles),
            $transaction,
            new ReceivedWebhooks($base->transaction),
            $base->actionFiles,
            new StoredFileReader($base->readSide, $base->fileStore),
        );
    }
}
