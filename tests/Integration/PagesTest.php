<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Domain\Page;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\UserController;
use Override;
use PHPUnit\Framework\TestCase;

final class PagesTest extends TestCase
{
    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $app = new Application(new Container(), debug: false);
        $app->routes(static function (Router $router): void {
            $router->get('/users', [UserController::class, 'index']);
            $router->get('/broken', static fn(): Page => new Page(0));
        });
        $this->client = new TestClient($app);
    }

    public function testItPaginatesAList(): void
    {
        $response = $this->client->get('/users?page=2&per_page=1');

        self::assertSame(200, $response->status());
        self::assertSame([
            'data' => [['id' => 2, 'name' => 'Grace']],
            'meta' => ['page' => 2, 'per_page' => 1, 'total' => 2, 'last_page' => 2],
        ], $response->json());
    }

    public function testItRejectsAPageSizeAboveTheMaximum(): void
    {
        $response = $this->client->get('/users?per_page=101');

        self::assertSame(
            [400, 'Use page >= 1 and per_page between 1 and 100.'],
            [$response->status(), $response->json()['detail'] ?? null],
        );
    }

    public function testItRejectsAPageWhoseOffsetOverflows(): void
    {
        self::assertSame(400, $this->client->get('/users?page=9223372036854775807')->status());
        self::assertSame(400, $this->client->get('/users?page=99999999999999999999')->status());
        self::assertSame(200, $this->client->get('/users?page=92233720368547758&per_page=100')->status());
    }

    public function testAWrongPageInTheCodeIsAnErrorOfTheServer(): void
    {
        self::assertSame(500, $this->client->get('/broken')->status());
    }
}
