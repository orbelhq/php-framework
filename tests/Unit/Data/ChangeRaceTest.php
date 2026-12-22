<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\JsonTable;
use Orbel\Data\SqlTable;
use Orbel\Database\Database;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\CancelWorker;
use Orbel\Tests\Fixtures\Processes;
use Override;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Of many workers that change one row at once, each one reads what the one before it wrote: a rule that refuses a
 * second change lets one worker through.
 */
final class ChangeRaceTest extends TestCase
{
    private const array ONE_CANCELS = [0, 9, 9, 9, 9, 9, 9, 9];

    private string $folder;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-change-race-' . bin2hex(random_bytes(4));
        Folders::create($this->folder, Folders::PRIVATE_FOLDER);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    #[Test]
    public function oneWorkerChangesARowOfAJsonFile(): void
    {
        $file = $this->folder . '/orders.json';
        new JsonTable($file)->insert(['state' => 'placed']);

        self::assertSame(self::ONE_CANCELS, Processes::exits(CancelWorker::command($file), 8));
    }

    #[Test]
    public function oneWorkerChangesARowOfSqlite(): void
    {
        $file = $this->folder . '/orders.sqlite';
        new SqlTable($this->sqlite($file), 'orders')->insert(['state' => 'placed']);

        self::assertSame(self::ONE_CANCELS, Processes::exits(CancelWorker::command($file), 8));
    }

    #[Test]
    public function aChangeOfAJsonFileHoldsTheLockOfTheTableUntilItEnds(): void
    {
        $file = $this->folder . '/orders.json';
        $orders = new JsonTable($file);
        $orders->insert(['state' => 'placed']);
        $free = static fn(): bool => self::lockable($file . '.lock');

        $orders->change(1, static fn(): array => ['state' => $free() ? 'unlocked' : 'locked']);

        self::assertSame(['id' => 1, 'state' => 'locked'], $orders->find(1));
        self::assertTrue($free());
    }

    #[Test]
    public function aChangeOfSqliteHoldsTheWriteLockFromItsStart(): void
    {
        $file = $this->folder . '/orders.sqlite';
        $db = $this->sqlite($file);
        $other = new PDO('sqlite:' . $file, options: [PDO::ATTR_TIMEOUT => 0]);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('database is locked');

        $db->writing(static fn(): int|false => $other->exec("INSERT INTO orders (state) VALUES ('placed')"));
    }

    /**
     * Whether another handle can take the lock of the file at once. OpenFile only waits for a lock, which the test
     * of a held lock cannot do: the probe is a plain `flock` that does not wait.
     */
    private static function lockable(string $lock): bool
    {
        $handle = fopen($lock, 'c');

        return is_resource($handle) && flock($handle, LOCK_EX | LOCK_NB);
    }

    private function sqlite(string $file): Database
    {
        $db = new Database(new PDO('sqlite:' . $file));
        $db->execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, state TEXT NOT NULL)');

        return $db;
    }
}
