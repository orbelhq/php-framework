<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use ArrayObject;
use Countable;
use Orbel\Container\Container;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Orbel\Tests\Fixtures\UserController;
use Override;
use PHPUnit\Framework\TestCase;

final class ControllerInvokerTest extends TestCase
{
    private Container $container;

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->container = new Container();
        $app = new Application($this->container, debug: true);
        $app->routes(static function (Router $router): void {
            $router->get('/limit', static fn(int $limit = 10): array => ['limit' => $limit]);
            $router->get('/counter', static fn(?Countable $counter = null): array => ['size' => $counter?->count()]);
            $router->get('/name', static fn(string $name): array => ['name' => $name]);
            $router->get('/users/{id}', [UserController::class, 'show']);
        });
        $this->client = new TestClient($app);
    }

    public function testAParameterOutsideTheRouteTakesItsDefault(): void
    {
        self::assertSame(['data' => ['limit' => 10]], $this->client->get('/limit')->json());
    }

    public function testAnOptionalServiceTakesItsDefaultUntilItIsRegistered(): void
    {
        self::assertSame(['data' => ['size' => null]], $this->client->get('/counter')->json());

        $this->container->instance(Countable::class, new ArrayObject(['a', 'b']));
        self::assertSame(['data' => ['size' => 2]], $this->client->get('/counter')->json());
    }

    public function testAParameterThatNothingProvidesIsAnError(): void
    {
        $response = $this->client->get('/name');

        self::assertSame(500, $response->status());
        self::assertSame('Cannot provide parameter $name to the controller.', $response->json()['detail'] ?? null);
    }

    public function testAControllerThatIsNotAnObjectIsAnError(): void
    {
        $this->container->set(UserController::class, static fn(): string => 'not a controller');

        $response = $this->client->get('/users/1');

        self::assertSame(500, $response->status());
        self::assertSame(
            sprintf('Controller "%s" is not an object.', UserController::class),
            $response->json()['detail'] ?? null,
        );
    }
}
