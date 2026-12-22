<?php

declare(strict_types=1);

namespace Orbel\Tests\Integration;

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
 * `$router->resource()` answers the types of its rules in every action, from the JSON files as from SQL.
 */
final class ResourceTypesTest extends TestCase
{
    private const array RULES = [
        'code' => 'required|string|unique:lamps',
        'lit' => 'required|boolean',
        'price' => 'required|numeric',
        'rooms' => 'nullable|array',
        'serial' => 'nullable|string|unique:lamps',
    ];

    private const array LAMP = ['code' => '007', 'lit' => true, 'price' => 12.5, 'rooms' => ['a'], 'serial' => null];

    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/orbel-types-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->path);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function storages(): array
    {
        return ['the JSON files' => [false], 'SQL' => [true]];
    }

    #[DataProvider('storages')]
    public function testEachActionAnswersTheTypesOfTheRules(bool $sql): void
    {
        $client = $this->client($sql);
        $lamp = ['id' => 1, ...self::LAMP];

        self::assertSame($lamp, $client->post('/lamps', self::LAMP)->json()['data']);
        self::assertSame($lamp, $client->get('/lamps/1')->json()['data']);
        self::assertSame([$lamp], $client->get('/lamps?lit=true')->json()['data']);
        self::assertSame(
            [...$lamp, 'lit' => false, 'rooms' => null],
            $client->patch('/lamps/1', ['lit' => false, 'rooms' => null])->json()['data'],
        );
        self::assertSame(404, $client->patch('/lamps/2', ['lit' => false])->status());
    }

    /**
     * SQL compares no row with a null value: two rows may lack the value of a `unique` field.
     */
    #[DataProvider('storages')]
    public function testANullValueIsNeverTaken(bool $sql): void
    {
        $client = $this->client($sql);
        $client->post('/lamps', self::LAMP);

        self::assertSame(201, $client->post('/lamps', ['code' => '008'] + self::LAMP)->status());
    }

    private function client(bool $sql): TestClient
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE lamps (id INTEGER PRIMARY KEY, code TEXT, lit INTEGER, price REAL, rooms TEXT, '
            . 'serial TEXT UNIQUE)');
        $container = new Container();
        $container->instance(Storage::class, new Storage($this->path, $sql ? static fn(): Database => $db : null));
        $app = new Application($container);
        $app->routes(static function (Router $router): void {
            $router->resource('lamps', self::RULES);
        });

        return new TestClient($app);
    }
}
