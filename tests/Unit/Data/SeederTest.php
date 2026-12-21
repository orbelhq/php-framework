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
}
