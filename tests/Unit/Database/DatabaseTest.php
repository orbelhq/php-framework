<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use DateTimeImmutable;
use Orbel\Config\Env;
use Orbel\Data\Model;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Migrator;
use Orbel\Domain\Page;
use Orbel\Filesystem\Folders;
use Override;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    /** A row of products as SQL stores it: the hydrator converts each field to its type. */
    private const array LAMP = [
        'name' => 'Lamp',
        'available' => 1,
        'status' => 'published',
        'tags' => '["light"]',
        'createdAt' => '2026-12-18 10:00:00',
    ];

    private Database $db;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->db = new Database(new PDO('sqlite::memory:'));
        $this->db->execute(
            'CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, available INTEGER, status TEXT, tags TEXT, '
            . 'createdAt TEXT)',
        );
        $this->directory = sys_get_temp_dir() . '/orbel-migrations-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    #[Test]
    public function shortcutsWriteAndReadRows(): void
    {
        $id = $this->db->insert('products', ['name' => 'Lamp', 'available' => 1]);

        self::assertSame(1, $id);
        self::assertSame(1, $this->db->update('products', $id, ['name' => 'Desk lamp']));
        self::assertSame('Desk lamp', $this->db->find('products', $id)['name'] ?? null);
        self::assertSame(
            [['id' => 1, 'name' => 'Desk lamp']],
            $this->db->select('SELECT id, name FROM products WHERE available = ?', [1]),
        );
        self::assertNull($this->db->first('products', ['name' => 'Chair']));
        self::assertTrue($this->db->delete('products', $id));
        self::assertSame([], $this->db->all('products'));
    }

    #[Test]
    public function rowsAreHydratedIntoTypedObjects(): void
    {
        $this->db->insert('products', self::LAMP);

        $product = Model::make(Product::class, $this->db->find('products', 1) ?? []);

        self::assertSame(
            [1, 'Lamp', true, Status::Published, ['light']],
            [$product->id, $product->name, $product->available, $product->status, $product->tags],
        );
        self::assertEquals(new DateTimeImmutable('2026-12-18 10:00:00'), $product->createdAt);
    }

    #[Test]
    public function itPaginatesAQuery(): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $this->db->insert('products', ['name' => $name]);
        }

        $page = $this->db->paginate('SELECT name FROM products ORDER BY id', [], new Page(2, 2));

        self::assertSame([['name' => 'C']], $page->records);
        self::assertSame(3, $page->pages->total);
    }

    #[Test]
    public function aTransactionInsideAnotherJoinsIt(): void
    {
        try {
            $this->db->transaction(self::insertInAnInnerTransactionThenStop(...));
        } catch (RuntimeException $error) {
            self::assertSame('stop', $error->getMessage());
        }

        self::assertSame([], $this->db->all('products'));
    }

    #[Test]
    public function aFailedTransactionIsRolledBack(): void
    {
        try {
            $this->db->transaction(self::insertThenStop(...));
        } catch (RuntimeException) {
        }

        self::assertSame([], $this->db->all('products'));
    }

    #[Test]
    public function onlyPlainIdentifiersAreAccepted(): void
    {
        $this->expectException(DatabaseException::class);

        $this->db->all('products; DROP TABLE products');
    }

    #[Test]
    public function anIdentifierWithATrailingNewLineIsRefused(): void
    {
        $this->expectException(DatabaseException::class);

        $this->db->insert('products', ["name\n" => 'Lamp']);
    }

    #[Test]
    public function migrationsRunOnce(): void
    {
        $directory = $this->directory;
        mkdir($directory);
        file_put_contents(
            $directory . '/0001_create_tags.sql',
            'CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT);',
        );
        $migrator = new Migrator($this->db, $directory);

        self::assertSame(['0001_create_tags.sql'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());
        self::assertSame(1, $this->db->insert('tags', ['name' => 'new']));
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/',
            (string) $migrator->status()['0001_create_tags.sql'],
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function servers(): array
    {
        return ['mysql' => ['mysql'], 'pgsql' => ['pgsql'], 'postgres' => ['postgres']];
    }

    #[Test]
    #[DataProvider('servers')]
    public function aDatabaseServerIsReachedAtItsHostAndPort(string $driver): void
    {
        $env = new Env(
            ['DB_CONNECTION' => $driver, 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_DATABASE' => 'shop'],
        );

        // Nothing listens on port 1: the driver of the server tries it and refuses the connection.
        $this->expectException(PDOException::class);
        Database::fromEnv($env)->select('SELECT 1');
    }

    #[Test]
    public function anUnknownConnectionIsRefused(): void
    {
        $this->expectExceptionObject(
            new DatabaseException('Unknown DB_CONNECTION "oracle": use sqlite, mysql or pgsql.'),
        );

        Database::fromEnv(new Env(['DB_CONNECTION' => 'oracle']));
    }

    private static function insertInAnInnerTransactionThenStop(Database $db): never
    {
        $db->transaction(static fn(Database $db): int => $db->insert('products', ['name' => 'Lamp']));

        self::assertCount(1, $db->all('products'));

        throw new RuntimeException('stop');
    }

    private static function insertThenStop(Database $db): never
    {
        $db->insert('products', ['name' => 'Lamp']);

        throw new RuntimeException('stop');
    }
}
