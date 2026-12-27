<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Closure;
use Orbel\Database\CheckedConnection;
use Orbel\Database\Database;
use Orbel\Filesystem\Files;
use Orbel\Tests\Fixtures\DroppedSqlite;
use Orbel\Tests\Fixtures\LosableServer;
use Orbel\Tests\Fixtures\ServerOnSqlite;
use Orbel\Tests\Fixtures\SqlError;
use Override;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A server that closes the connection between two requests, or during one.
 */
final class LostConnectionTest extends TestCase
{
    private string $file;

    private LosableServer $server;

    private Database $db;

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'orbel-lost-');
        $this->server = new LosableServer($this->file);
        $this->db = $this->server->database();
    }

    #[Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), Files::matching($this->file . '*'));
    }

    public function testTheFirstStatementConnects(): void
    {
        $this->db->recheck();
        self::assertSame(0, $this->server->opened);

        $this->db->runScript('CREATE TABLE tags (id INTEGER PRIMARY KEY)');
        self::assertSame(1, $this->server->opened);
        self::assertSame([], $this->server->last->checks);
        self::assertSame(PDO::ERRMODE_EXCEPTION, $this->server->last->getAttribute(PDO::ATTR_ERRMODE));
    }

    public function testAConnectionThatStillAnswersIsKeptAndCheckedOnce(): void
    {
        $this->createTags();
        $this->db->recheck();
        self::add($this->db, 'php');
        self::add($this->db, 'go');

        self::assertSame(1, $this->server->opened);
        self::assertSame(['SELECT 1'], $this->server->last->checks);
    }

    public function testALostConnectionIsOpenedAgainForTheNextRequest(): void
    {
        $this->createTags();
        $this->server->last->isLost = true;
        $this->db->recheck();

        self::add($this->db, 'php');
        self::assertSame(1, $this->db->lastId());
        self::assertSame(3, $this->server->opened);
        self::assertSame(PDO::ERRMODE_EXCEPTION, $this->server->last->getAttribute(PDO::ATTR_ERRMODE));
    }

    /**
     * The driver of MySQL alone reads this setting: a frozen server accepts the connection, then says nothing.
     *
     * @param list<string> $expected
     */
    #[TestWith([30, ['35', '5', '5', '35']])]
    #[TestWith([0, ['86400', '5', '5', '86400']])]
    public function testAfterAFailureAConnectionThatWaitsLittleIsTriedFirst(int $limit, array $expected): void
    {
        $waits = [];
        $server = new DroppedSqlite('sqlite::memory:');
        $connection = new CheckedConnection(static function () use (&$waits, $server): PDO {
            $waits[] = ini_get('mysqlnd.net_read_timeout');

            return count($waits) === 2 ? throw new SqlError('08006') : $server;
        });
        $connection->limit($limit);
        $connection->driver();
        $server->isLost = true;
        $connection->recheck();
        self::refusal($connection->driver(...));
        $connection->driver();

        // The last one is the setting of PHP, put back.
        self::assertSame([...$expected, '86400'], [...$waits, ini_get('mysqlnd.net_read_timeout')]);
    }

    public function testATransactionStartsOnTheNewConnection(): void
    {
        $this->createTags();
        $this->server->last->isLost = true;
        $this->db->recheck();

        $this->db->transaction(static fn(Database $db): int => self::add($db, 'php'));

        self::assertFalse($this->server->last->inTransaction());
        self::assertSame([['name' => 'php']], $this->db->select('SELECT name FROM tags'));
    }

    public function testAWriteThatLosesTheConnectionIsNeverRunAgain(): void
    {
        $this->createTags();
        $this->server->last->isLost = true;
        $write = fn(): int => self::add($this->db, 'php');

        self::assertSame('The server closed the connection.', self::refusal($write));
        self::assertSame(1, $this->server->opened);

        $this->db->recheck();
        self::assertSame([], $this->db->select('SELECT * FROM tags'));
    }

    /**
     * @param Closure(): mixed $write
     */
    private static function refusal(Closure $write): string
    {
        try {
            $write();
        } catch (PDOException $error) {
            return $error->getMessage();
        }

        return '';
    }

    private static function add(Database $db, string $name): int
    {
        return $db->run('INSERT INTO tags (name) VALUES (?)', [$name]);
    }

    private function createTags(): void
    {
        $this->db->runScript('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT)');
    }

    public function testTheLimitOfAStatementIsSetOnceOnEachConnection(): void
    {
        $opened = [];
        $database = new Database(static function () use (&$opened): PDO {
            return $opened[] = new ServerOnSqlite('pgsql', 'app');
        });
        $database->select('SELECT 1');
        $database->limit(30);
        $database->select('SELECT 1');
        $database->limit(30);
        $database->select('SELECT 1');

        self::assertSame(['SET statement_timeout = 30000'], $opened[0]->scripts ?? null);
    }

    public function testWithoutALimitTheDatabaseKeepsItsOwn(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $database = new Database($server);
        $database->limit(0);
        $database->select('SELECT 1');

        self::assertSame([], $server->scripts);
    }

    public function testAServerThatBecameAReplicaIsLeftForTheNextRequest(): void
    {
        $opened = [];
        $database = new Database(static function () use (&$opened): PDO {
            return $opened[] = new ServerOnSqlite('pgsql', 'app');
        });
        self::assertTrue($database->isWritable());
        $database->recheck();
        self::assertTrue($database->isWritable());
        self::assertCount(1, $opened);

        $opened[0]->readOnly = 'on';
        self::assertFalse($database->isWritable());
        $database->recheck();

        // The first of the two others finds out whether the server answers.
        self::assertTrue($database->isWritable());
        self::assertCount(3, $opened);
    }

    public function testAServerThatOnlyReadsServesUntilAnotherOneAnswers(): void
    {
        $server = new ServerOnSqlite('pgsql', 'app');
        $server->readOnly = 'on';
        $tries = 0;
        $seen = [];
        $database = new Database(static function () use (&$tries, $server): PDO {
            return ++$tries === 1 ? $server : throw new SqlError('08006');
        });

        foreach ([0, 0, 0, 1_000_000] as $pause) {
            usleep($pause);
            $database->recheck();
            self::assertCount(1, $database->select('SELECT 1'));
            $seen[] = $tries;
        }

        self::assertSame([1, 2, 2, 3], $seen);
    }

    public function testAReplicaThatOnlyReadsIsKept(): void
    {
        $opened = 0;
        $server = new ServerOnSqlite('pgsql', 'app');
        $server->readOnly = 'on';
        $replica = CheckedConnection::readOnly(static function () use (&$opened, $server): PDO {
            ++$opened;

            return $server;
        });
        $database = new Database(new CheckedConnection(static fn(): PDO => new PDO('sqlite::memory:'), $replica));
        $database->replica()->select('SELECT 1');
        $database->recheck();
        $database->replica()->select('SELECT 1');

        self::assertSame(1, $opened);
    }

    public function testAServerThatOrbelDoesNotKnowHasOnlyToAnswer(): void
    {
        self::assertTrue(new Database(new ServerOnSqlite('oci', 'app'))->isWritable());
    }
}
