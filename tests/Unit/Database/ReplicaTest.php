<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Closure;
use InvalidArgumentException;
use Orbel\Data\Tables;
use Orbel\Database\CheckedConnection;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\DatabaseUrl;
use Orbel\Tests\Fixtures\DroppedSqlite;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use Orbel\Tests\Fixtures\SqlError;
use Orbel\Tests\Unit\Data\Post;
use Override;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A main database and its replica, two databases of SQLite here, so that a row says where it was read.
 */
final class ReplicaTest extends TestCase
{
    private DroppedSqlite $main;

    private DroppedSqlite $copy;

    private Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->main = self::holding('main');
        $this->copy = self::holding('replica');
        $replica = new CheckedConnection(fn(): PDO => $this->copy);
        $this->database = new Database(new CheckedConnection(fn(): PDO => $this->main, $replica));
    }

    private static function holding(string $name): DroppedSqlite
    {
        $pdo = new DroppedSqlite('sqlite::memory:');
        $pdo->exec(sprintf("CREATE TABLE places (name TEXT); INSERT INTO places VALUES ('%s')", $name));

        return $pdo;
    }

    private static function place(Database $database): mixed
    {
        return $database->select('SELECT name FROM places')[0]['name'] ?? null;
    }

    public function testTheReadsGoToTheReplicaOnlyWhenTheyAskForIt(): void
    {
        self::assertSame('main', self::place($this->database));
        self::assertSame('replica', self::place($this->database->replica()));
        self::assertSame('replica', self::place($this->database->replica()->replica()));
    }

    public function testAReadInsideATransactionIsPartOfIt(): void
    {
        $replica = $this->database->replica();
        $inside = $this->database->transaction(static function (Database $database) use ($replica): mixed {
            self::assertTrue($replica->inTransaction());
            $database->run("UPDATE places SET name = 'changed'");

            return self::place($replica);
        });

        self::assertSame('changed', $inside);
        self::assertFalse($replica->inTransaction());
        self::assertSame('replica', self::place($replica));
    }

    public function testAReadOfTheReplicaNeverConnectsToTheMainDatabase(): void
    {
        $isMainOpen = false;
        $main = static function () use (&$isMainOpen): PDO {
            $isMainOpen = true;

            return self::holding('main');
        };
        $database = new Database(new CheckedConnection($main, new CheckedConnection(fn(): PDO => $this->copy)));

        self::assertFalse($database->inTransaction());
        self::assertSame('replica', self::place($database->replica()));
        self::assertFalse($isMainOpen);
    }

    public function testWithoutAReplicaTheReadsShareTheConnectionOfTheMainDatabase(): void
    {
        $database = Database::open('sqlite::memory:', '');
        $database->runScript("CREATE TABLE places (name TEXT); INSERT INTO places VALUES ('main')");

        self::assertSame('main', self::place($database->replica()));
    }

    /**
     * @param Closure(Database): mixed $write
     */
    #[DataProvider('writes')]
    public function testEveryWriteIsRefusedWithOrWithoutAReplica(Closure $write): void
    {
        $alone = Database::open('sqlite::memory:', '');
        $refusal = 'A replica only reads: write with the tables or the database that it comes from.';

        self::assertSame($refusal, self::refusal($write, $alone->replica()));
        self::assertSame($refusal, self::refusal($write, $this->database->replica()));
        $inside = fn(): string => self::refusal($write, $this->database->replica());
        self::assertSame($refusal, $this->database->transaction($inside));
    }

    /**
     * @return iterable<string, array{Closure(Database): mixed}>
     */
    public static function writes(): iterable
    {
        yield 'run' => [static fn(Database $replica): int => $replica->run('DELETE FROM places')];

        yield 'script' => [static fn(Database $replica): null => $replica->runScript('DELETE FROM places')];

        yield 'erase' => [static fn(Database $replica): null => $replica->erase()];

        yield 'transaction' => [static fn(Database $replica): int => $replica->transaction(static fn(): int => 1)];

        yield 'table' => [
            static fn(Database $replica): object => new Tables($replica)->of(Post::class)->create(['title' => 'a']),
        ];
    }

    /**
     * @param Closure(Database): mixed $write
     */
    private static function refusal(Closure $write, Database $replica): string
    {
        try {
            $write($replica);
        } catch (DatabaseException $error) {
            return $error->getMessage();
        }

        return '';
    }

    public function testTheTablesOfTheReplicaAreMadeOnce(): void
    {
        $tables = new Tables($this->database);

        self::assertSame('replica', self::place($tables->replica()->database));
        self::assertSame($tables->replica(), $tables->replica());
    }

    public function testTheLimitOfARequestHoldsInTheReplicaToo(): void
    {
        $opened = [];
        $server = static function () use (&$opened): PDO {
            return $opened[] = new ServerOnSqlite('pgsql', 'app');
        };
        $database = new Database(new CheckedConnection(fn(): PDO => $this->main, new CheckedConnection($server)));
        $database->limit(7);
        $database->replica()->select('SELECT 1');

        self::assertSame(['SET statement_timeout = 7000'], $opened[0]->scripts ?? null);
    }

    public function testTheReplicaCanHaveALimitOfItsOwn(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $reads = new CheckedConnection(static fn(): PDO => $server);
        $replica = new Database(new CheckedConnection(fn(): PDO => $this->main, $reads))->replica();
        $replica->limit(3);
        $replica->select('SELECT 1');

        self::assertSame(['SET statement_timeout = 3000'], $server->scripts);
    }

    public function testARequestChecksTheReplicaToo(): void
    {
        self::place($this->database->replica());
        $this->database->recheck();
        self::place($this->database->replica());
        self::assertSame(['SELECT 1'], $this->copy->checks);
        $this->database->replica()->recheck();
        self::place($this->database->replica());
        self::assertSame(['SELECT 1', 'SELECT 1'], $this->copy->checks);
    }

    #[TestWith(['postgres://db/shop', 'mysql://copy/shop'])]
    #[TestWith(['mysql://db/shop', 'postgres://copy/shop'])]
    #[TestWith(['mysql://db/shop', 'sqlite:copy.sqlite'])]
    #[TestWith(['sqlite:shop.sqlite', 'sqlite:copy.sqlite'])]
    public function testAReplicaIsAServerOfTheSameDatabase(string $url, string $readUrl): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'DATABASE_READ_URL must name a server of the same database as DATABASE_URL, PostgreSQL or MySQL.',
        ));

        Database::open($url, '', $readUrl);
    }

    public function testAWrongAddressNamesItsSettingAndHidesItsPassword(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'DATABASE_READ_URL must be sqlite:path, postgres://user:password@host/name or '
                . 'mysql://user:password@host/name.',
        ));

        new DatabaseUrl('postgres://db/shop', '')->replica('postgres://ada:secret@/shop');
    }

    #[TestWith(['postgres', 'postgresql'])]
    #[TestWith(['mysql', 'mysql'])]
    public function testNothingConnectsBeforeTheFirstRead(string $scheme, string $readScheme): void
    {
        $database = Database::open($scheme . '://nowhere.invalid/shop', '', $readScheme . '://copy.invalid/shop');

        self::assertFalse($database->replica()->inTransaction());
    }

    #[TestWith(['pgsql', 'SET default_transaction_read_only = on'])]
    #[TestWith(['mysql', 'SET SESSION TRANSACTION READ ONLY'])]
    public function testTheSessionOfAReplicaOnlyReads(string $driver, string $statement): void
    {
        $server = new ServerOnSqlite($driver, 'app');
        $replica = CheckedConnection::readOnly(static fn(): PDO => $server);

        new Database(new CheckedConnection(fn(): PDO => $this->main, $replica))->replica()->select('SELECT 1');

        self::assertSame([$statement], $server->scripts);
    }

    #[TestWith(['25006', 'A replica only reads: this statement writes, or locks rows.'])]
    #[TestWith(['42703', 'SQLSTATE[42703]: Refused by the server'])]
    public function testAWriteHiddenInAReadIsAFaultOfTheCode(string $state, string $message): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $server->createFunction('nextval', static fn(): never => throw new SqlError($state));
        $replica = new CheckedConnection(static fn(): PDO => $server);
        $database = new Database(new CheckedConnection(fn(): PDO => $this->main, $replica));

        $this->expectExceptionMessage($message);

        $database->replica()->select("SELECT nextval('orders')");
    }

    public function testADatabaseThatOrbelDoesNotKnowKeepsItsError(): void
    {
        $this->expectExceptionMessage('no such column: nope');

        new Database(new ServerOnSqlite('oci', 'app'))->replica()->select('SELECT nope');
    }

    public function testTheMainDatabaseKeepsTheErrorOfItsServer(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $server->createFunction('nextval', static fn(): never => throw new SqlError('25006'));

        $this->expectException(SqlError::class);

        new Database($server)->select("SELECT nextval('orders')");
    }

    public function testTheTransactionOfARequestThatStoppedIsNotOneOfTheNext(): void
    {
        $this->database->runScript('BEGIN');
        self::assertSame('main', self::place($this->database->replica()));

        $this->database->recheck();

        self::assertSame('replica', self::place($this->database->replica()));
    }
}
