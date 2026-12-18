<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use PHPUnit\Framework\TestCase;

final class ResourceTest extends TestCase
{
    private string $path;

    private TestClient $client;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-resource-' . bin2hex(random_bytes(4));
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path));
        $app = new Application($container, new Router(), new VersionPolicy(), debug: false);
        $app->routes(static function (Router $router): void {
            $router->version(1, static function (Router $router): void {
                $router->resource('products', ['name' => 'required|string|max:120', 'price' => 'required|integer|min:0']);
                $router->resource('tags', ['name' => 'required|string'], only: ['index', 'show']);
            });
        });
        $this->client = new TestClient($app);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path . '/data/products.json')) {
            unlink($this->path . '/data/products.json');
            rmdir($this->path . '/data');
        }

        if (is_dir($this->path)) {
            rmdir($this->path);
        }
    }

    public function testOneLineServesACompleteApi(): void
    {
        $created = $this->client->post('/v1/products', ['name' => 'Lamp', 'price' => 40]);

        self::assertSame(201, $created->status());
        self::assertSame(['data' => ['id' => 1, 'name' => 'Lamp', 'price' => 40]], $created->json());
        self::assertSame(['id' => 1, 'name' => 'Lamp', 'price' => 40], $this->client->get('/v1/products/1')->json()['data']);

        $updated = $this->client->patch('/v1/products/1', ['price' => 35]);

        self::assertSame(['id' => 1, 'name' => 'Lamp', 'price' => 35], $updated->json()['data']);
        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 1, 'last_page' => 1], $this->client->get('/v1/products')->json()['meta']);
        self::assertSame(204, $this->client->delete('/v1/products/1')->status());
        self::assertSame(404, $this->client->get('/v1/products/1')->status());
    }

    public function testCreationIsValidated(): void
    {
        $response = $this->client->post('/v1/products', ['name' => 'Lamp']);

        self::assertSame(422, $response->status());
        self::assertSame(['price' => ['The price field is required.']], $response->json()['errors']);
    }

    public function testOnlyKeepsTheListedActions(): void
    {
        self::assertSame(200, $this->client->get('/v1/tags')->status());
        self::assertSame(405, $this->client->post('/v1/tags', ['name' => 'new'])->status());
    }
}
