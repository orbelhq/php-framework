<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\AskedSqlite;
use Orbel\Tests\Fixtures\Writers;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The writes of the workers, which share a file of SQLite and no memory.
 */
final class TurnsTest extends TestCase
{
    private const string INSERT = 'INSERT INTO notes (writer) VALUES (?)';

    private string $folder;

    private Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orbel-turns-' . bin2hex(random_bytes(4));
        $this->database = $this->open();
        $this->database->runScript('CREATE TABLE notes (id INTEGER PRIMARY KEY, writer TEXT)');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->folder);
    }

    /**
     * Without its turn, a write that waits sleeps for up to 100 ms, and others pass before it again and again: one
     * process then writes three times as much as another, or more. The time of a wait would also tell that of the disk.
     *
     * @param list<string> $options those of PHP
     */
    #[TestWith([[]])]
    #[TestWith([['-d', 'disable_functions=posix_mkfifo']])]
    public function testEachWorkerWritesInItsTurn(array $options): void
    {
        $shares = new Writers($this->folder, $options)->shares(8, 1.0);

        self::assertGreaterThan(end($shares) / 2, $shares[0]);
    }

    /**
     * The one that waits gives up when a connection does. Meanwhile it asks SQLite often, and sleeps between two tries.
     */
    public function testAWriteWaitsNoLongerThanItsConnection(): void
    {
        $pdo = new AskedSqlite('sqlite:' . $this->folder . '/database.sqlite');
        $pdo->exec('PRAGMA busy_timeout = 300');
        $other = new Database($pdo);
        $start = microtime(true);
        $this->database->transaction(fn() => $this->assertBusy($other));
        $waited = microtime(true) - $start;

        self::assertEqualsWithDelta(1.0, $waited, 0.7);
        self::assertGreaterThan(5, $pdo->asked);
        self::assertLessThan(100, $pdo->asked);
        self::assertSame([['timeout' => 300]], $other->select('PRAGMA busy_timeout'));
        self::assertSame(1, $other->run(self::INSERT, ['next']));
    }

    public function testAWriteGetsTheTurnOfAProcessThatDied(): void
    {
        $code = '$database->transaction(function () { echo "held\n"; sleep(60); });';
        $holder = new Writers($this->folder)->start($code);
        self::assertSame('held', $holder->line());
        $code = 'echo "ready\n", $database->run($argv[3], ["next"]);';
        $writer = new Writers($this->folder)->start($code, [self::INSERT]);
        self::assertSame('ready', $writer->line());
        usleep(100_000);
        $holder->kill();

        self::assertSame('1', $writer->rest());
    }

    public function testAWriteWaitsForItsTurnBeforeItAsksSqlite(): void
    {
        // The writer starts before the lock is taken: it would hold a copy of the lock otherwise.
        $code = 'echo "ready\n"; fgets(STDIN); echo $database->run($argv[3], ["next"]);';
        $writer = new Writers($this->folder)->start($code, [self::INSERT]);
        self::assertSame('ready', $writer->line());
        $queue = $this->queue();
        self::assertTrue(flock($queue, LOCK_EX));
        $writer->tell('write');
        usleep(200_000);
        self::assertSame([], $this->database->select('SELECT * FROM notes'));
        fclose($queue);

        self::assertSame('1', $writer->rest());
    }

    /**
     * The next one is then alone to ask SQLite, and the end of this one wakes it.
     */
    public function testAnOpenTransactionGivesItsTurnAndItsEndRings(): void
    {
        $this->database->run(self::INSERT, ['first']);
        $queue = $this->queue();
        $bell = fopen($this->folder . '/database.sqlite-bell', 'r+n');
        self::assertIsResource($bell);
        fread($bell, 10);

        $this->database->transaction(static function () use ($queue, $bell): void {
            self::assertTrue(flock($queue, LOCK_EX | LOCK_NB));
            flock($queue, LOCK_UN);
            self::assertSame('', fread($bell, 10));
        });

        self::assertSame('.', fread($bell, 10));
    }

    public function testAReadWaitsForNoTurn(): void
    {
        $other = $this->open();
        $read = static fn(): array => $other->select("SELECT replace('a', 'a', 'b') AS b");

        self::assertSame([['b' => 'b']], $this->database->transaction($read));
    }

    /**
     * SQLite refuses them in a transaction, or they open one.
     */
    #[TestWith(['VACUUM'])]
    #[TestWith(["-- An INSERT\n/* or a\nDELETE */ pragma user_version = 3"])]
    #[TestWith(['BEGIN IMMEDIATE'])]
    public function testAStatementThatNoTransactionTakesRunsAlone(string $sql): void
    {
        $this->database->run($sql);

        self::assertSame($sql === 'BEGIN IMMEDIATE', $this->database->inTransaction());
    }

    public function testAStatementThatFailsLeavesNoTransactionAndNoTurnTaken(): void
    {
        $this->database->run('INSERT INTO notes (id) VALUES (1)');

        try {
            $this->database->run('INSERT INTO notes (id) VALUES (2), (1)');
            self::fail('The id is there twice.');
        } catch (PDOException) {
            self::assertFalse($this->database->inTransaction());
        }

        self::assertSame(1, $this->open()->run(self::INSERT, ['next']));
        self::assertSame([['count' => 2]], $this->database->select('SELECT COUNT(*) AS count FROM notes'));
    }

    public function testAWriteWhoseRowsNobodyReadsIsKept(): void
    {
        $this->database->run('INSERT INTO notes (writer) VALUES (?), (?) RETURNING id', ['first', 'next']);

        self::assertFalse($this->database->inTransaction());
        self::assertSame([['count' => 2]], $this->open()->select('SELECT COUNT(*) AS count FROM notes'));
    }

    public function testAWorkMayEndItsTransactionItself(): void
    {
        $this->database->transaction(static function (Database $database): void {
            $database->run(self::INSERT, ['first']);
            $database->runScript('COMMIT');
        });

        self::assertSame([['count' => 1]], $this->open()->select('SELECT COUNT(*) AS count FROM notes'));
    }

    public function testAReplicaRefusesAWriteThatGivesRowsBack(): void
    {
        $write = fn(): array => $this->database->replica()->select(self::INSERT . ' RETURNING id', ['hidden']);
        $this->database->transaction(function () use ($write): void {
            try {
                $write();
                self::fail('The replica wrote in the transaction of the main database.');
            } catch (DatabaseException $error) {
                self::assertSame('A replica only reads: this statement writes.', $error->getMessage());
            }
        });
        $this->expectException(DatabaseException::class);

        $write();
    }

    /**
     * Whoever writes in the database opens them: they have its mode, whatever the one that new files get.
     */
    public function testTheFilesOfTheTurnsHaveTheModeOfTheDatabase(): void
    {
        chmod($this->folder . '/database.sqlite', 0o660);
        $this->database->run(self::INSERT, ['first']);

        self::assertSame('file', $this->kind('-turn'));
        self::assertSame('fifo', $this->kind('-bell'));
        self::assertSame([0o660, 0o660], [$this->mode('-turn'), $this->mode('-bell')]);
    }

    /**
     * Such as one that a copy of the folder made a plain file.
     */
    public function testABellThatIsNoPipeIsLeftAlone(): void
    {
        Files::write($this->folder . '/database.sqlite-bell', '');

        $other = $this->open();
        $other->runScript('PRAGMA busy_timeout = 50');
        $this->database->transaction(fn() => $this->assertBusy($other));

        self::assertSame(1, $other->run(self::INSERT, ['next']));
        self::assertSame('', Files::contents($this->folder . '/database.sqlite-bell'));
    }

    public function testAFolderThatTakesNoFileIsReported(): void
    {
        chmod($this->folder, 0o500);

        try {
            $this->database->run(self::INSERT, ['none']);
            self::fail('The write took no turn.');
        } catch (FilesystemException $error) {
            self::assertStringContainsString('database.sqlite-turn', $error->getMessage());
        } finally {
            chmod($this->folder, 0o700);
        }
    }

    /**
     * The file whose lock is the turn, made here before the first write.
     *
     * @return resource
     */
    private function queue(): mixed
    {
        $queue = fopen($this->folder . '/database.sqlite-turn', 'c+');
        self::assertIsResource($queue);

        return $queue;
    }

    private function kind(string $suffix): string|false
    {
        return filetype($this->folder . '/database.sqlite' . $suffix);
    }

    private function mode(string $suffix): int
    {
        return (int) fileperms($this->folder . '/database.sqlite' . $suffix) & 0o777;
    }

    private function assertBusy(Database $database): void
    {
        try {
            $database->run(self::INSERT, ['late']);
            self::fail('Two writes ran at once.');
        } catch (PDOException $error) {
            self::assertSame(5, $error->errorInfo[1] ?? null);
        }
    }

    private function open(): Database
    {
        return Database::open('sqlite:' . $this->folder . '/database.sqlite', '');
    }
}
