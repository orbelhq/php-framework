<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * The server is its own replica here: what is told apart is the session, which only reads.
 */
final class ReplicaServerTest extends TestCase
{
    private const array REFUSALS = ['mysql' => '1792', 'pgsql' => '25006'];

    public function testTheServerRefusesAWriteHiddenInARead(): void
    {
        $database = self::open();
        $database->runScript('DROP TABLE IF EXISTS replica_notes');
        $database->runScript('CREATE TABLE replica_notes (id INTEGER)');
        $code = self::REFUSALS[$database->driver()] ?? 'unknown driver';

        try {
            $database->replica()->select('INSERT INTO replica_notes VALUES (1)');
            self::fail('A replica only reads.');
        } catch (PDOException $error) {
            self::assertStringContainsString($code, $error->getMessage());
        }

        self::assertSame([], $database->replica()->select('SELECT id FROM replica_notes'));
        $database->runScript('DROP TABLE replica_notes');
    }

    public function testAReplicaThatTheServerClosedIsOpenedAgainForTheNextRequest(): void
    {
        $database = self::open();
        $isMysql = $database->driver() === 'mysql';
        $session = $isMysql ? 'SELECT CONNECTION_ID() AS id' : 'SELECT pg_backend_pid() AS id';
        [['id' => $id]] = $database->replica()->select($session);
        self::assertIsInt($id);
        $database->runScript(sprintf($isMysql ? 'KILL %d' : 'SELECT pg_terminate_backend(%d, 5000)', $id));

        $database->recheck();

        self::assertCount(1, $database->replica()->select('SELECT 1 AS one'));
    }

    private static function open(): Database
    {
        $url = (string) getenv('DATABASE_URL');

        return Database::open($url, '', $url);
    }
}
