<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Fake;
use Orbel\Data\Seeder;
use Orbel\Data\Storage;
use Orbel\Database\Database;
use Orbel\Filesystem\Folders;
use PDO;
use PHPUnit\Framework\TestCase;

final class SeederTest extends TestCase
{
    public function testItFillsAnSqlTableWithNumberedRows(): void
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $seeder = new Seeder(new Storage(sys_get_temp_dir(), static fn(): Database => $db));

        $seeder->table('tags', 2, static fn(Fake $fake, int $number): array => ['name' => 'tag ' . $number]);

        self::assertSame([['id' => 1, 'name' => 'tag 1'], ['id' => 2, 'name' => 'tag 2']], $db->all('tags'));
        self::assertSame(['tags' => 2], $seeder->counts);
    }

    public function testASeedOfNoRowLeavesTheStorageUntouched(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-seeder-' . bin2hex(random_bytes(4));
        $seeder = new Seeder(new Storage($folder));

        $seeder->table('tags', 0, static fn(): array => ['name' => 'never']);

        self::assertDirectoryDoesNotExist($folder);
        self::assertSame(['tags' => 0], $seeder->counts);
    }

    public function testTheCountsOfATableAddUpAndANegativeCountIsNone(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-seeder-' . bin2hex(random_bytes(4));
        $seeder = new Seeder(new Storage($folder));
        $row = static fn(Fake $fake, int $number): array => ['name' => 'tag ' . $number];

        $seeder->table('tags', 1, $row);
        $seeder->table('tags', 2, $row);
        $seeder->table('tags', -1, $row);
        Folders::remove($folder);

        self::assertSame(['tags' => 3], $seeder->counts);
    }

    public function testASqlTableThatHoldsRowsIsLeftAsItIs(): void
    {
        $db = new Database(new PDO('sqlite::memory:'));
        $db->execute('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $db->execute("INSERT INTO tags (name) VALUES ('kept')");
        $seeder = new Seeder(new Storage(sys_get_temp_dir(), static fn(): Database => $db));

        $seeder->table('tags', 2, static fn(): never => self::fail('A table that holds rows gets no row.'));

        self::assertSame([['id' => 1, 'name' => 'kept']], $db->all('tags'));
        self::assertSame([], $seeder->counts);
        self::assertSame(['tags'], $seeder->skipped);
    }

    public function testAJsonTableThatHoldsRowsIsLeftAsItIsAndTheOthersAreSeeded(): void
    {
        $folder = sys_get_temp_dir() . '/orbel-seeder-' . bin2hex(random_bytes(4));
        $seeder = self::seedNextToAKeptTag(new Storage($folder));
        $tags = new Storage($folder)->table('tags')->firstRows(10);
        Folders::remove($folder);

        self::assertSame([['id' => 1, 'name' => 'kept']], $tags);
        self::assertSame(['users' => 1], $seeder->counts);
        self::assertSame(['tags'], $seeder->skipped);
    }

    /**
     * Seeds two tags and a user, once the storage holds a tag.
     */
    private static function seedNextToAKeptTag(Storage $storage): Seeder
    {
        $storage->table('tags')->insert(['name' => 'kept']);
        $seeder = new Seeder($storage);
        $row = static fn(Fake $fake, int $number): array => ['name' => 'row ' . $number];
        $seeder->table('tags', 2, $row);
        $seeder->table('users', 1, $row);

        return $seeder;
    }
}
