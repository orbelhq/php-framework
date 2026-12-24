<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\ExpiredRows;
use Override;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ExpiredRowsTest extends TestCase
{
    private Database $database;

    private ExpiredRows $rows;

    #[Override]
    protected function setUp(): void
    {
        $this->database = Database::open('sqlite::memory:', '');
        $this->database->runScript('CREATE TABLE counters (id TEXT PRIMARY KEY, expires_at INTEGER)');
        $this->rows = new ExpiredRows($this->database, 'counters');
    }

    public function testEachBatchLeavesTheOthersToTheNextOne(): void
    {
        $this->insert(2 * ExpiredRows::BATCH + 1, time());
        $this->database->run("INSERT INTO counters VALUES ('live', ?)", [time() + 60]);
        $batches = $this->rows->deleting();
        $left = [];

        while ($batches->valid()) {
            $left[] = $this->left();
            $batches->next();
        }

        self::assertSame([ExpiredRows::BATCH + 2, 2], $left);
        self::assertSame([['id' => 'live']], $this->database->select('SELECT id FROM counters'));
    }

    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith([ExpiredRows::BATCH])]
    #[TestWith([ExpiredRows::BATCH + 1])]
    public function testAllTheExpiredRowsAreDeleted(int $count): void
    {
        $this->insert($count, 1);
        $this->rows->delete();

        self::assertSame(0, $this->left());
    }

    public function testRowsThatAnotherMachineDeletedFirstEndThePrune(): void
    {
        $this->insert(ExpiredRows::BATCH, 1);
        $this->database->runScript(
            'CREATE TRIGGER gone BEFORE DELETE ON counters BEGIN SELECT RAISE(IGNORE); END',
        );
        $this->rows->delete();

        self::assertSame(ExpiredRows::BATCH, $this->left());
    }

    public function testABatchThatAnotherMachineDeletedInPartIsNotTheLast(): void
    {
        $this->insert(ExpiredRows::BATCH + 1, 1);
        $last = (string) ExpiredRows::BATCH;
        $this->database->runScript(
            "CREATE TRIGGER gone BEFORE DELETE ON counters WHEN old.id NOT IN ('0', '{$last}')
                BEGIN SELECT RAISE(IGNORE); END",
        );
        $this->rows->delete();

        self::assertSame([], $this->database->select('SELECT id FROM counters WHERE id = ?', [$last]));
    }

    public function testARowWrittenAgainBeforeItsDeleteStays(): void
    {
        $server = new class ('sqlite::memory:') extends PDO {
            /**
             * @param array<mixed> $options
             */
            #[Override]
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                if (str_starts_with($query, 'DELETE')) {
                    $this->exec("UPDATE counters SET expires_at = 9999999999 WHERE id = 'renewed'");
                }

                return parent::prepare($query, $options);
            }
        };
        $server->exec('CREATE TABLE counters (id TEXT PRIMARY KEY, expires_at INTEGER)');
        $server->exec("INSERT INTO counters VALUES ('renewed', 1), ('over', 1)");
        $database = new Database($server);
        new ExpiredRows($database, 'counters')->delete();

        self::assertSame([['id' => 'renewed']], $database->select('SELECT id FROM counters'));
    }

    private function insert(int $count, int $expiry): void
    {
        for ($id = 0; $id < $count; $id++) {
            $this->database->run('INSERT INTO counters VALUES (?, ?)', [$id, $expiry]);
        }
    }

    private function left(): int
    {
        return count($this->database->select('SELECT id FROM counters'));
    }
}
