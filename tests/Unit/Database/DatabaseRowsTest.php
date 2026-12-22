<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Data\Model;
use Orbel\Database\Database;
use Orbel\Database\Migrator;
use Orbel\Domain\Page;
use Orbel\Filesystem\Folders;
use Override;
use PDO;
use PHPUnit\Framework\TestCase;

final class DatabaseRowsTest extends TestCase
{
    private Database $db;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->db = new Database(new PDO('sqlite::memory:'));
        $this->db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT, uses INTEGER)');
        $this->directory = sys_get_temp_dir() . '/orbel-migrations-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->directory);
    }

    public function testAnUpdateChangesEveryGivenColumn(): void
    {
        $id = $this->db->insert('tags', ['name' => 'php', 'uses' => 1]);

        self::assertSame(1, $this->db->update('tags', $id, ['name' => 'go', 'uses' => 2]));
        self::assertSame(['id' => 1, 'name' => 'go', 'uses' => 2], $this->db->find('tags', $id));
    }

    public function testTheIdOfARowIsItsNumberOrZero(): void
    {
        self::assertSame([7, 0, 0], [Database::idOf(['id' => '7']), Database::idOf(['id' => 'x']), Database::idOf([])]);
    }

    public function testAColumnWithANumberForNameKeepsAnIntegerKey(): void
    {
        self::assertSame([[1 => 1, 'name' => 'php']], $this->db->select("SELECT 1, 'php' AS name"));
    }

    public function testRowsStayAssociativeWhenThePdoChangesItsFetchMode(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $db = new Database($pdo);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ);
        $db->execute("CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT); INSERT INTO tags (name) VALUES ('php')");

        self::assertSame([['id' => 1, 'name' => 'php']], $db->select('SELECT * FROM tags'));
    }

    public function testAPageCanBeHydratedIntoObjects(): void
    {
        foreach (['php', 'go', 'rust'] as $uses => $name) {
            $this->db->insert('tags', ['name' => $name, 'uses' => $uses]);
        }

        $page = $this->db->paginate('SELECT * FROM tags ORDER BY id', [], new Page(1, 2))
            ->map(static fn(array $row): Tag => Model::make(Tag::class, $row));

        self::assertEquals([
            Model::make(Tag::class, ['id' => 1, 'name' => 'php', 'uses' => 0]),
            Model::make(Tag::class, ['id' => 2, 'name' => 'go', 'uses' => 1]),
        ], $page->records);
        self::assertSame(3, $page->pages->total);
    }

    public function testEveryNewMigrationIsAppliedAfterTheOnesAlreadyApplied(): void
    {
        $this->migration('0001_create_posts.sql', 'CREATE TABLE posts (id INTEGER PRIMARY KEY);');
        $migrator = new Migrator($this->db, $this->directory);
        $migrator->migrate();
        $this->migration('0002_create_users.sql', 'CREATE TABLE users (id INTEGER PRIMARY KEY);');
        $this->migration('0003_create_likes.sql', 'CREATE TABLE likes (id INTEGER PRIMARY KEY);');

        self::assertSame(['0002_create_users.sql', '0003_create_likes.sql'], $migrator->migrate());
        self::assertSame(1, $this->db->insert('likes', ['id' => 1]));
    }

    private function migration(string $name, string $sql): void
    {
        file_put_contents($this->directory . '/' . $name, $sql);
    }
}
