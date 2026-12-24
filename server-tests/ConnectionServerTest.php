<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Database\Database;
use PDOException;
use PHPUnit\Framework\TestCase;

final class ConnectionServerTest extends TestCase
{
    private const array SESSION = [
        'mysql' => 'SELECT CONNECTION_ID() AS id',
        'pgsql' => 'SELECT pg_backend_pid() AS id',
    ];

    private const array CLOSE = ['mysql' => 'KILL %d', 'pgsql' => 'SELECT pg_terminate_backend(%d, 5000)'];

    public function testAConnectionThatTheServerClosedIsOpenedAgain(): void
    {
        $database = self::open();
        $driver = $database->driver();
        [['id' => $session]] = $database->select(self::SESSION[$driver] ?? '');
        self::assertIsInt($session);
        self::open()->runScript(sprintf(self::CLOSE[$driver] ?? '', $session));

        $database->recheck();

        self::assertSame(1, count($database->select('SELECT 1 AS one')));
    }

    public function testAConnectionOpenedAgainHasTheLimitOfTheFirst(): void
    {
        $database = self::open();
        $database->limit(7);
        $driver = $database->driver();
        $limit = $driver === 'pgsql'
            ? "SELECT current_setting('statement_timeout') AS seconds"
            : "SELECT CONCAT(@@SESSION.max_execution_time DIV 1000, 's') AS seconds";
        [['id' => $session]] = $database->select(self::SESSION[$driver] ?? '');
        self::assertIsInt($session);
        self::assertSame([['seconds' => '7s']], $database->select($limit));

        self::open()->runScript(sprintf(self::CLOSE[$driver] ?? '', $session));
        $database->recheck();

        self::assertSame([['seconds' => '7s']], $database->select($limit));
    }

    public function testAnAuthorityThatIsNoFileStopsATlsConnection(): void
    {
        $this->expectException(PDOException::class);

        self::open('?sslmode=verify-full&sslrootcert=none.pem&ssl-ca=none.pem')->select('SELECT 1');
    }

    public function testAConnectionThatMustBeEncryptedNeverFallsBackToPlainText(): void
    {
        $this->expectException(PDOException::class);

        self::open('?sslmode=require&ssl-ca=/etc/hostname')->select('SELECT 1');
    }

    private static function open(string $options = ''): Database
    {
        return Database::open(getenv('DATABASE_URL') . $options, '/nowhere');
    }

    public function testAStatementThatRunsForTooLongIsStoppedAsABusyDatabase(): void
    {
        $database = self::open();
        $database->limit(1);
        $slow = $database->driver() === 'pgsql'
            ? 'SELECT pg_sleep(5)'
            : 'SELECT COUNT(*) FROM information_schema.columns a, information_schema.columns b, '
                . 'information_schema.columns c';

        try {
            $database->select($slow);
            self::fail('The statement should be stopped.');
        } catch (PDOException $error) {
            self::assertTrue($database->dialect()->isStopped($error));
        }

        self::assertSame(1, count($database->select('SELECT 1 AS one')));
    }

    public function testAValueIsNeverWrittenInTheStatement(): void
    {
        $rows = self::open()->select("SELECT ? AS one, 'it''s' AS two", ["\\' OR 1=1 -- "]);

        self::assertSame([['one' => "\\' OR 1=1 -- ", 'two' => "it's"]], $rows);
        $this->expectException(PDOException::class);

        self::open()->select('SELECT 1; SELECT 2');
    }

    public function testANameMayBeWrittenTwice(): void
    {
        $sql = 'SELECT 1 AS one WHERE :name = :name AND :other <> :name';

        self::assertCount(1, self::open()->select($sql, ['name' => "o'neil", 'other' => 'ada']));
    }

    /**
     * MySQL does not stop such a statement, nor one of a server that is frozen: its driver gives up five seconds after
     * the limit.
     */
    public function testAnAnswerThatNeverComesIsGivenUp(): void
    {
        $database = self::open();
        $database->limit(1);
        $isMysql = $database->driver() === 'mysql';
        $start = hrtime(true);

        try {
            $database->run($isMysql ? 'DO SLEEP(30)' : 'SELECT pg_sleep(30)');
            self::fail('The read should be given up.');
        } catch (PDOException $error) {
            $dialect = $database->dialect();
            self::assertTrue($isMysql ? $dialect->isLost($error) : $dialect->isStopped($error));
        }

        self::assertEqualsWithDelta($isMysql ? 6 : 1, (hrtime(true) - $start) / 1_000_000_000, 2);
        $database->recheck();
        self::assertCount(1, $database->select('SELECT 1 AS one'));
    }
}
