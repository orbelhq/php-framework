<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Session;

use Orbel\Database\Database;
use Orbel\Session\DatabaseSessions;
use Orbel\Tests\Contracts\SessionsContract;
use Orbel\Tests\Fixtures\MysqlOnSqlite;
use Override;
use PDOException;

final class DatabaseSessionsTest extends SessionsContract
{
    #[Override]
    protected static function open(): Database
    {
        return Database::open('sqlite::memory:', '');
    }

    /**
     * SQLite refuses the words that MySQL has to replace a row: they were asked for.
     */
    public function testMysqlReplacesARowInItsOwnWords(): void
    {
        $server = new MysqlOnSqlite();
        $server->exec('CREATE TABLE sessions (id TEXT PRIMARY KEY, content TEXT, expires_at INTEGER)');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('near "DUPLICATE": syntax error');

        new DatabaseSessions(new Database($server))->set('a', [], 60);
    }
}
