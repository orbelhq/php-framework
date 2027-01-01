<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Closure;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\ScalarQuery;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\OrderByClause;
use Orbel\Persistence\Statement\PageCursor;
use Orbel\Testing\TestClock;
use Orbel\Testing\TestEngine;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class TestEngineTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesTheTimeOfTheTestToTheDatabase(string $server): void
    {
        $clock = new TestClock();
        $engine = new TestEngine(self::engine($server), $clock);
        $clock->advance('1 day');

        $time = ScalarQuery::value($engine->open(), "SELECT {$engine->currentTime()}");

        self::assertStringStartsWith('2030-01-08 12:00:00', $time);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheTimeOfTheTestForALongStatement(string $server): void
    {
        $engine = new TestEngine(self::engine($server), new TestClock());

        self::assertStringContainsString('2030-01-07', $engine->withStatementLimit(60)->currentTime());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesTheRestToTheDatabase(string $server): void
    {
        $real = self::engine($server);

        $engine = new TestEngine($real, new TestClock());

        self::assertSame(
            [$real->name(), $real->hasOneWriter(), $real->forUpdate(), $real->forUpdateSkipLocked()],
            [$engine->name(), $engine->hasOneWriter(), $engine->forUpdate(), $engine->forUpdateSkipLocked()],
        );
        self::assertEquals($real->backup(), $engine->backup());
        self::assertSame($real->steps('SELECT 1'), $engine->steps('SELECT 1'));
        self::assertSame($real->unsafeReason($real->open()), $engine->unsafeReason($engine->open()));
        self::assertSame($real->canDropTables($real->open()), $engine->canDropTables($engine->open()));
        self::assertSame($real->tableNames(), $engine->tableNames());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsAnErrorAsTheDatabaseDoes(string $server): void
    {
        $engine = new TestEngine(self::engine($server), new TestClock());
        $connection = $engine->open();
        $error = self::errorOf(static fn() => $connection->run('SELECT * FROM nowhere'));

        self::assertSame(Failure::MissingTable, $engine->failure($error));
        self::assertFalse($engine->isTemporary($error));
        self::assertSame('', $engine->key($connection, $error));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsTheNextPageAsTheDatabaseDoes(string $server): void
    {
        $real = self::engine($server);
        $order = OrderByClause::in('FROM orders ORDER BY title');
        $last = PageCursor::at(new Row(['title' => 'Emma', 'id' => 'a']), $order);

        $next = new TestEngine($real, new TestClock())->after('title', '>', $last);

        self::assertEquals($real->after('title', '>', $last), $next);
    }

    /** @param Closure(): void $work */
    private static function errorOf(Closure $work): SqlError
    {
        try {
            $work();
        } catch (SqlError $error) {
            return $error;
        }

        self::fail('The database accepted this.');
    }

    private static function engine(string $server): Engine
    {
        return DatabaseUrl::engine('DATABASE_URL', TestDatabase::empty($server)->address, []);
    }
}
