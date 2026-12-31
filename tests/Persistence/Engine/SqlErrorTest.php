<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class SqlErrorTest extends TestCase
{
    private const array SILENT = [
        'sqlite' => 'SELECT an_unknown_function()',
        'mysql' => 'SELECT sleep(6)',
        'postgresql' => 'SELECT pg_sleep(6)',
    ];

    private const array CLOSING = [
        'sqlite' => ['SELECT an_unknown_function()', 'HY000'],
        'mysql' => ['KILL CONNECTION_ID()', '70100'],
        'postgresql' => ['SELECT pg_terminate_backend(pg_backend_pid())', '08006'],
    ];

    /** The state of the refusal: only PostgreSQL knows COPY. */
    private const array COPYING = ['sqlite' => 'HY000', 'mysql' => '42000', 'postgresql' => '57014'];

    private const array SENDING = ['sqlite' => 'HY000', 'mysql' => '42000', 'postgresql' => '0A000'];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAStatementThatWaitsForLines(string $server): void
    {
        $engine = TestDatabase::empty($server)->connection->engine;
        $connection = $engine->open();

        $this->expectExceptionObject(new SqlError(self::COPYING[$engine->name()] ?? '', ''));

        $connection->run('CREATE TEMPORARY TABLE a (id INTEGER); COPY a FROM STDIN');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAStatementThatSendsLinesWithoutARow(string $server): void
    {
        $engine = TestDatabase::empty($server)->connection->engine;
        $connection = $engine->open();

        $this->expectExceptionObject(new SqlError(self::SENDING[$engine->name()] ?? '', ''));

        $connection->run('COPY (SELECT 1) TO STDOUT');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesMoreValuesThanAStatementHolds(string $server): void
    {
        $values = range(1, 300_000);
        $connection = TestDatabase::empty($server)->connection->engine->open();

        try {
            $connection->query(Statement::of('SELECT 1 WHERE 1 IN (?)', [$values]));
            self::fail('It took all of them.');
        } catch (SqlError $error) {
            self::assertNotSame(SqlError::CONNECTION_FAILURE, $error->state);
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSaysThatTheDatabaseClosedIt(string $server): void
    {
        $engine = TestDatabase::empty($server)->connection->engine;
        [$closing, $state] = self::CLOSING[$engine->name()] ?? ['', ''];
        $connection = $engine->open();

        $this->expectExceptionObject(new SqlError($state, ''));

        $connection->run($closing);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsListeningToADatabaseThatSaysNothing(string $server): void
    {
        $engine = TestDatabase::empty($server)->connection->engine;
        $connection = $engine->withStatementLimit(0)->open();
        $start = hrtime(true);

        try {
            $connection->run(self::SILENT[$engine->name()] ?? '');
            self::fail('It waited.');
        } catch (SqlError) {
            unset($connection);
            self::assertLessThan(4, (hrtime(true) - $start) / 1e9);
        }
    }

    public function testSaysWhyItDoesNotOpen(): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', "postgresql://ann:it's@127.0.0.1:1/shop", []);

        try {
            $engine->open();
            self::fail('Somebody answered.');
        } catch (SqlError $error) {
            self::assertSame('08006', $error->state);
            self::assertStringContainsString('Connection refused', $error->sentence);
        }
    }
}
