<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Isolation;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class OpenConnectionTest extends TestCase
{
    private const array EXTREMES = [
        'sqlite' => 'SELECT 9e999 AS most, -9e999 AS least',
        'mysql' => 'SELECT 1e308 AS most, -1e308 AS least',
        'postgresql' => "SELECT 'Infinity'::float8 AS most, '-Infinity'::float8 AS least",
    ];

    private const array NOT_A_NUMBER = [
        'sqlite' => 'SELECT 0.0 / 0',
        'mysql' => 'SELECT 0.0 / 0',
        'postgresql' => "SELECT 'NaN'::float8",
    ];

    private const array BYTES = [
        'sqlite' => "SELECT x'FF00'",
        'mysql' => "SELECT x'FF00'",
        'postgresql' => "SELECT '\\xFF00'::bytea",
    ];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsAWholeNumberATextAndNothing(string $server): void
    {
        $result = self::open($server)->query(Statement::of("SELECT 7 AS whole, 'é' AS text, NULL AS missing", []));

        self::assertSame([['whole' => 7, 'text' => 'é', 'missing' => null]], $result->rows);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsANumberThatIsNotExact(string $server): void
    {
        $result = self::open($server)->query(Statement::of('SELECT CAST(1.5 AS DOUBLE PRECISION) AS half', []));

        self::assertSame([['half' => 1.5]], $result->rows);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsAndReadsFalse(string $server): void
    {
        $statement = Statement::of('SELECT 1 = 2 AS same FROM (SELECT 1 AS one) AS line WHERE (1 = 2) = ?', [false]);

        $result = self::open($server)->query($statement);

        self::assertFalse((bool) ($result->firstColumn()[0] ?? true));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testPutsEachValueAtItsPlace(string $server): void
    {
        $statement = Statement::of("SELECT ? AS first, 'it''s ?' AS sign, ? AS last -- ?", ['a', 'b']);

        $result = self::open($server)->query($statement);

        self::assertSame([['first' => 'a', 'sign' => "it's ?", 'last' => 'b']], $result->rows);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSendsALongText(string $server): void
    {
        $text = str_repeat('0123456789', 1_000_000);

        $result = self::open($server)->query(Statement::of('SELECT length(?) AS size', [$text]));

        self::assertSame([['size' => 10_000_000]], $result->rows);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountsTheLinesThatItChanges(string $server): void
    {
        $connection = TestDatabase::withCrates($server)->connection;
        $counts = [];

        $connection->migrate(static function () use ($connection, &$counts): void {
            $all = Statement::of('UPDATE transaction_locks SET slot = slot WHERE slot < ?', [3]);
            $counts = [$connection->execute($all), count($connection->rows(Statement::of('SELECT 1 AS one', [])))];
        });

        self::assertSame([3, 1], $counts);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsTheLargestNumbers(string $server): void
    {
        $row = self::ask($server, self::EXTREMES)->rows[0] ?? [];

        self::assertGreaterThan(1e300, $row['most'] ?? null);
        self::assertLessThan(-1e300, $row['least'] ?? null);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesNotReadZeroForWhatIsNotANumber(string $server): void
    {
        $value = self::ask($server, self::NOT_A_NUMBER)->firstColumn()[0] ?? null;

        self::assertTrue($value === null || (is_float($value) && is_nan($value)));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testReadsBytes(string $server): void
    {
        self::assertSame(["\xFF\x00"], self::ask($server, self::BYTES)->firstColumn());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesNoLockOnceItIsLost(string $server): void
    {
        $engine = TestDatabase::withCrates($server)->connection->engine;
        $next = $engine->open();
        $lost = $engine->open();
        self::lock($engine, $lost);

        unset($lost);

        self::assertCount(1, self::lock($engine, $next)->rows);
    }

    private static function open(string $server): OpenConnection
    {
        return TestDatabase::empty($server)->connection->engine->open();
    }

    /** @param array<string, string> $questions by database */
    private static function ask(string $server, array $questions): Result
    {
        $engine = TestDatabase::empty($server)->connection->engine;

        return $engine->open()->query(Statement::of($questions[$engine->name()] ?? '', []));
    }

    private static function lock(Engine $engine, OpenConnection $connection): Result
    {
        array_map($connection->run(...), $engine->begin(Isolation::ReadCommitted));

        return $connection->query(Statement::of(
            "SELECT slot FROM transaction_locks WHERE slot = 1{$engine->forUpdate()}",
            [],
        ));
    }
}
