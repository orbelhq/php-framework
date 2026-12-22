<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

use Closure;
use Orbel\Container\Container;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Filesystem\Folders;
use Orbel\Foundation\Application;
use Orbel\Routing\Router;
use Orbel\Testing\TestClient;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A resource whose field is a list of objects, from the JSON files as from SQL.
 */
final class OrderLinesTest extends TestCase
{
    private const array RULES = [
        'lines' => 'required|array|max:9',
        'lines.*.product' => 'string',
        'lines.*.quantity' => 'required|integer',
    ];

    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-lines-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->path);
    }

    /**
     * @return iterable<string, array{(Closure(): Database)|null}>
     */
    public static function storages(): iterable
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, lines TEXT)');

        yield 'the JSON files' => [null];

        yield 'SQL' => [static fn(): Database => $db];
    }

    /**
     * @param (Closure(): Database)|null $database
     */
    #[DataProvider('storages')]
    public function testAListIsStoredAndReplacedWhole(?Closure $database): void
    {
        $client = $this->client($database);
        $line = ['product' => 'Lamp', 'quantity' => 2];
        $created = $client->post('/orders', ['lines' => [$line + ['price' => 0], ['quantity' => 1]]]);
        $changed = $client->patch('/orders/1', ['lines' => [['quantity' => 3]]]);
        $refused = $client->patch('/orders/1', ['lines' => [['product' => 'Lamp']]]);

        self::assertSame(['id' => 1, 'lines' => [$line, ['quantity' => 1]]], $created->json()['data']);
        self::assertSame(['id' => 1, 'lines' => [['quantity' => 3]]], $changed->json()['data']);
        self::assertSame(422, $refused->status());
    }

    /**
     * @param (Closure(): Database)|null $database
     */
    private function client(?Closure $database): TestClient
    {
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path, $database));
        $app = new Application($container);
        $app->routes(static function (Router $router): void {
            $router->resource('orders', self::RULES);
        });

        return new TestClient($app);
    }
}
