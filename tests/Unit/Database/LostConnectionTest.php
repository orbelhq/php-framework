<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Closure;
use Orbel\Database\Database;
use Orbel\Tests\Fixtures\LosableServer;
use Override;
use PDO;
use PDOException;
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
        unlink($this->file);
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
        self::assertSame(2, $this->server->opened);
        self::assertSame(PDO::ERRMODE_EXCEPTION, $this->server->last->getAttribute(PDO::ATTR_ERRMODE));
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
     * @param Closure(): int $write
     */
    private static function refusal(Closure $write): string
    {
        try {
            return (string) $write();
        } catch (PDOException $error) {
            return $error->getMessage();
        }
    }

    private static function add(Database $db, string $name): int
    {
        return $db->run('INSERT INTO tags (name) VALUES (?)', [$name]);
    }

    private function createTags(): void
    {
        $this->db->runScript('CREATE TABLE tags (id INTEGER PRIMARY KEY, name TEXT)');
    }
}
