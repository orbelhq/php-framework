<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use LogicException;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Security\ApiKeys\ApiKeyRoutes;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\SignedRequests;
use Orbel\Tests\Routing\Depot\AddCrate;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ApiKeyRoutesTest extends TestCase
{
    public function testOpensItsAddressesAsSoonAsARouteAcceptsAKey(): void
    {
        self::assertSame(
            ['/v1/crates', '/v1/api-keys', '/v1/api-keys', '/v1/api-keys/revoke-all', '/v1/api-keys/{apiKeyId}'],
            array_column(ApiKeyRoutes::addTo(self::accepting(ApiKeys::class)), 'path'),
        );
    }

    public function testOpensThemForSignedRequestsToo(): void
    {
        $routes = self::accepting(SignedRequests::class);

        self::assertCount(5, ApiKeyRoutes::addTo($routes));
        self::assertTrue(ApiKeyRoutes::acceptSignedRequests($routes));
        self::assertFalse(ApiKeyRoutes::acceptSignedRequests(self::accepting(ApiKeys::class)));
    }

    public function testOpensNoAddressWithoutIt(): void
    {
        self::assertSame(['/v1/crates'], array_column(ApiKeyRoutes::addTo(self::accepting()), 'path'));
    }

    public function testLeavesTheOtherCallersToTheProject(): void
    {
        $routes = self::accepting(ApiKeys::class, stdClass::class);

        self::assertSame([stdClass::class], ApiKeyRoutes::callersOfTheProject($routes));
        self::assertFalse(ApiKeyRoutes::areNeededBy(self::accepting(stdClass::class)));
    }

    public function testRefusesASimpleKeyWhereARequestMustBeSigned(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('(J57)');

        ApiKeyRoutes::refuseTwoWays(self::accepting(ApiKeys::class, SignedRequests::class));
    }

    /**
     * @param class-string ...$programs
     * @return list<Route>
     */
    private static function accepting(string ...$programs): array
    {
        return RouteCollector::in(static function () use ($programs): void {
            $route = Route::post('/v1/crates', AddCrate::class, 201);
            array_map($route->accepts(...), $programs);
        }, 'The test')->routes;
    }
}
