<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use LogicException;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Observability\ProgramPage;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ConnectionTest extends TestCase
{
    private const string COUNT = 'WITH RECURSIVE numbers (n) AS '
        . '(SELECT 1 UNION ALL SELECT n + 1 FROM numbers WHERE n < ?) SELECT count(*) AS total FROM numbers';

    private const array SLOW = [
        'sqlite' => [self::COUNT, 8_000_000],
        'mysql' => ['SELECT sleep(? / 10) AS done', 6],
        'postgresql' => ['SELECT pg_sleep(? / 10.0) IS NULL AS done', 6],
    ];

    private const array LONG = [
        'sqlite' => 'SELECT 1 AS done',
        'mysql' => 'SELECT count(*) AS total FROM information_schema.columns a, information_schema.columns b',
        'postgresql' => 'SELECT pg_sleep(3) IS NULL AS done',
    ];

    private const array WAIT = [
        'sqlite' => 'SELECT 1 AS done',
        'mysql' => 'SELECT sleep(4) AS done',
        'postgresql' => 'SELECT pg_sleep(2) IS NULL AS done',
    ];

    private const array LIMIT = [
        'sqlite' => 'SELECT 1 AS seconds',
        'mysql' => 'SELECT @@max_execution_time AS seconds',
        'postgresql' => "SELECT current_setting('statement_timeout') AS seconds",
    ];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWritesASlowStatementInTheLogsWithoutItsValues(string $server): void
    {
        $base = TestDatabase::empty($server);
        [$sql, $value] = self::SLOW[$base->connection->engine->name()] ?? ['', 0];
        $reader = Reader::ofTheLogs();

        $base->connection->read(Statement::of($sql, [$value]));

        $lines = $reader->lines();
        self::assertSame(['database.slow'], array_column($lines, 'event.name'));
        self::assertSame([$sql], array_column($lines, 'db.query.text'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsAStatementThatLastsLongerThanItsLimit(string $server): void
    {
        $connection = TestDatabase::empty($server)->connection;
        $count = Statement::of(self::LONG[$connection->engine->name()] ?? '', []);
        $isStopped = static function () use ($connection, $count): bool {
            try {
                return $connection->read($count) === [];
            } catch (DatabaseError) {
                return true;
            }
        };

        self::assertSame($connection->engine->name() !== 'sqlite', $connection->withStatementLimit(1, $isStopped));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesTheirTimeBackToTheOtherStatements(string $server): void
    {
        $connection = TestDatabase::empty($server)->connection;
        $limit = Statement::of(self::LIMIT[$connection->engine->name()] ?? '', []);
        $before = $connection->read($limit);

        $connection->withStatementLimit(20, static fn(): array => $connection->read($limit));

        self::assertEquals($before, $connection->read($limit));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLetsAMigrationLast(string $server): void
    {
        $connection = TestDatabase::empty($server)->connection;
        $wait = self::WAIT[$connection->engine->name()] ?? '';

        $connection->withStatementLimit(1, static fn() => $connection->migrate(
            static function () use ($connection, $wait): void {
                $connection->rows(Statement::of($wait, []));
            },
        ));

        self::assertCount(1, $connection->read(Statement::of('SELECT 1 AS done', [])));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testMeasuresAStatementByItsNameAndItsDatabase(string $server): void
    {
        apcu_clear_cache();
        $connection = TestDatabase::empty($server)->connection;

        $connection->read(Statement::of('SELECT 1', []));

        $labels = "db_system_name=\"{$connection->engine->name()}\",db_operation_name=\"SELECT\"";
        self::assertStringContainsString("operation_duration_seconds_count{{$labels}} 1\n", ProgramPage::text());
    }

    public function testDoesNotWaitTwiceForAServerThatAcceptsAndSaysNothing(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($silent);
        $address = 'mysql://ann:secret@' . stream_socket_get_name($silent, false) . '/shop';
        $connection = new Connection(DatabaseUrl::engine('DATABASE_URL', $address, []), Metrics::ofTheProgram());
        $start = hrtime(true);

        try {
            $connection->withStatementLimit(1, fn() => $connection->read(Statement::of('SELECT 1', [])));
            self::fail('Nobody answered.');
        } catch (DatabaseError $error) {
            self::assertSame(Failure::ConnectionLost, $error->failure);
            self::assertLessThan(5, (hrtime(true) - $start) / 1e9);
        }
    }

    public function testRefusesAServerThatLosesWhatItStored(): void
    {
        $engine = self::createStub(Engine::class);
        $engine->method('open')->willReturn(self::createStub(OpenConnection::class));
        $engine->method('unsafeReason')->willReturn('fsync is off');

        $this->expectExceptionObject(new LogicException('This database cannot be used: fsync is off.'));

        new Connection($engine, Metrics::ofTheProgram())->refuseUnsafeServer();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSeesAnAccountThatCanDeleteATable(string $server): void
    {
        $connection = TestDatabase::withCrates($server)->connection;

        self::assertSame($connection->engine->name() !== 'sqlite', $connection->canDropTables());
    }

    public function testKeepsTheConnectionOfADatabaseWithoutALimit(): void
    {
        $connection = TestDatabase::empty('sqlite:')->connection;
        $connection->script('CREATE TEMPORARY TABLE here (id INTEGER)');
        $here = Statement::of('SELECT id FROM here', []);

        self::assertSame([], $connection->withStatementLimit(20, static fn(): array => $connection->read($here)));
    }
}
