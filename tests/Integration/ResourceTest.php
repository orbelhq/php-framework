<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Routing\VersionPolicy;
use Orbel\Testing\TestClient;
use Orbel\Testing\TestResponse;
use Override;
use PDO;
use PHPUnit\Framework\TestCase;

final class ResourceTest extends TestCase
{
    private string $path;

    private TestClient $client;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-resource-' . bin2hex(random_bytes(4));
        $this->client = self::client(new Storage($this->path));
    }

    private static function client(Storage $storage): TestClient
    {
        $container = new Container();
        $container->instance(Storage::class, $storage);
        $app = new Application($container, new Router(), new VersionPolicy(), debug: false);
        $app->routes(static fn(Router $router) => $router->version(1, self::v1(...)));

        return new TestClient($app);
    }

    private static function v1(Router $router): void
    {
        $router->resource(
            'products',
            ['name' => 'required|string|max:120|unique:products', 'price' => 'required|integer|min:0'],
        );
        $router->resource('tags', ['name' => 'required|string'], only: ['index', 'show']);
    }

    #[Override]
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
        self::assertCompleteApi($this->client);
    }

    public function testTheSqlStorageServesTheSameApi(): void
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT NOT NULL, price INTEGER NOT NULL)');

        self::assertCompleteApi(self::client(new Storage($this->path, static fn(): Database => $db)));
        self::assertFileDoesNotExist($this->path . '/data/products.json');
    }

    private static function assertCompleteApi(TestClient $client): void
    {
        self::assertCreatesShowsAndChanges($client);
        self::assertListsSortedAndFiltered($client);
        self::assertChecksAndDeletes($client);
    }

    private static function assertCreatesShowsAndChanges(TestClient $client): void
    {
        $created = $client->post('/v1/products', ['name' => 'Lamp', 'price' => 40]);

        self::assertSame(201, $created->status());
        self::assertSame(['data' => ['id' => 1, 'name' => 'Lamp', 'price' => 40]], $created->json());
        self::assertSame(['id' => 1, 'name' => 'Lamp', 'price' => 40], $client->get('/v1/products/1')->json()['data']);

        $updated = $client->patch('/v1/products/1', ['price' => 35]);

        self::assertSame(['id' => 1, 'name' => 'Lamp', 'price' => 35], $updated->json()['data']);
        self::assertSame(
            ['page' => 1, 'per_page' => 20, 'total' => 1, 'last_page' => 1],
            $client->get('/v1/products')->json()['meta'],
        );
    }

    private static function assertListsSortedAndFiltered(TestClient $client): void
    {
        $client->post('/v1/products', ['name' => 'Desk', 'price' => 90]);
        $client->post('/v1/products', ['name' => 'Chair', 'price' => 35]);

        self::assertSame([3, 1], self::column($client->get('/v1/products?price=35&sort=-id'), 'id'));
        self::assertSame(['Chair', 'Desk', 'Lamp'], self::column($client->get('/v1/products?sort=name'), 'name'));
        self::assertSame(422, $client->get('/v1/products?sort=secret')->status());
    }

    private static function assertChecksAndDeletes(TestClient $client): void
    {
        self::assertSame(422, $client->post('/v1/products', ['name' => 'Desk', 'price' => 1])->status());
        self::assertSame(200, $client->patch('/v1/products/2', ['name' => 'Desk'])->status());
        self::assertSame(204, $client->delete('/v1/products/1')->status());
        self::assertSame(404, $client->get('/v1/products/1')->status());
    }

    /**
     * @return list<mixed>
     */
    private static function column(TestResponse $response, string $name): array
    {
        $rows = $response->json()['data'];

        return is_array($rows) ? array_column($rows, $name) : [];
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
