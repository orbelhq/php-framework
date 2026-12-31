<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing;

use Closure;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteTransaction;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\OldLoans;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class RouteTransactionTest extends TestCase
{
    private const array LIMIT = [
        'sqlite' => "SELECT 'none' AS seconds",
        'mysql' => 'SELECT CAST(@@max_execution_time AS CHAR) AS seconds',
        'postgresql' => "SELECT current_setting('statement_timeout') AS seconds",
    ];

    private const array GIVEN = ['sqlite' => 'none', 'mysql' => '40000', 'postgresql' => '40s'];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsTheCopyWhenTheRouteAsksForIt(string $server): void
    {
        $base = self::named($server, 'main')->withCopy(self::named($server, 'copy'));
        $read = self::route(static fn(): Route => Route::get('/v1/loans', OldLoans::class)->fromReplica());

        self::assertSame(['copy'], self::namesReadBy($read, $base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsTheMainDatabaseOtherwise(string $server): void
    {
        $base = self::named($server, 'main')->withCopy(self::named($server, 'copy'));
        $read = self::route(static fn(): Route => Route::get('/v1/loans', OldLoans::class));

        self::assertSame(['main'], self::namesReadBy($read, $base));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesTheTimeOfTheRouteToEachStatement(string $server): void
    {
        $base = TestDatabase::empty($server);
        $engine = $base->connection->engine->name();
        $statement = Statement::of(self::LIMIT[$engine] ?? '', []);
        $limit = static fn(): array => $base->connection->read($statement);
        $slow = self::route(static fn(): Route => Route::get('/v1/loans', OldLoans::class)->timeout('40 seconds'));

        $given = new RouteTransaction($base->transaction, $base->readSide)->run($slow, $limit);

        self::assertEquals([new Row(['seconds' => self::GIVEN[$engine] ?? ''])], $given);
    }

    /** @param Closure(): Route $write */
    private static function route(Closure $write): Route
    {
        return array_first(RouteCollector::in($write, 'LoanRoutes.php')->routes) ?? self::fail('No route.');
    }

    private static function named(string $server, string $name): TestDatabase
    {
        $base = TestDatabase::empty($server);
        $base->prepare('CREATE TABLE names (name VARCHAR(40) PRIMARY KEY)');
        $base->transaction->run(static fn(): int => $base->transaction->execute('INSERT INTO names VALUES (?)', $name));

        return $base;
    }

    /** @return list<string> */
    private static function namesReadBy(Route $route, TestDatabase $base): array
    {
        $read = static fn(): array => $base->reads()->rows('SELECT name FROM names');
        $rows = new RouteTransaction($base->transaction, $base->readSide)->run($route, $read);

        return array_map(static fn(Row $row): string => $row->text('name'), $rows);
    }
}
