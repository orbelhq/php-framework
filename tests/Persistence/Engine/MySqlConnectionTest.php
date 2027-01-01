<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use ArrayObject;
use Closure;
use Orbel\Persistence\DatabaseError;
use Orbel\Persistence\Engine\MySqlConnection;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class MySqlConnectionTest extends TestCase
{
    private const string WRITE = 'UPDATE crates SET version = 2';

    private const array LONG_WRITES = [
        'sqlite' => 'UPDATE no_table SET slot = 1',
        'mysql' => 'UPDATE transaction_locks SET slot = slot WHERE sleep(20) = 0',
        'postgresql' => 'UPDATE transaction_locks SET slot = slot WHERE pg_sleep(20) IS NULL',
    ];

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testFreesTheLocksOfAWriteThatLastsTooLong(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $write = self::LONG_WRITES[$base->connection->engine->name()] ?? '';

        $failure = self::failureOf(static fn() => $base->connection->withStatementLimit(
            1,
            static fn() => $base->transaction->run(static function () use ($base, $write): void {
                $base->transaction->lock('crates');
                $base->transaction->execute($write);
            }),
        ));

        $start = hrtime(true);
        $other = $base->again()->transaction;
        $other->run(static fn() => $other->lock('crates'));
        self::assertInstanceOf(DatabaseError::class, $failure);
        self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9);
    }

    public function testEndsTheStatementOfARequestThatStops(): void
    {
        $sent = new ArrayObject();
        /** @var ArrayObject<int, MySqlConnection> $requests */
        $requests = new ArrayObject();
        $server = self::server(static function () use ($requests): void {
            foreach ($requests as $request) {
                $request->stopWaiting();
            }
        });
        $connection = new MySqlConnection($server, 12, static fn(): OpenConnection => self::witness($sent));
        $requests->append($connection);

        $connection->run(self::WRITE);
        $connection->stopWaiting();

        self::assertSame(['KILL 42'], $sent->getArrayCopy());
    }

    public function testKeepsAConnectionWhoseStatementFailsAtOnce(): void
    {
        $sent = new ArrayObject();
        $server = self::server(static fn() => throw new SqlError('23000', 'Duplicate entry', 1062));
        $connection = new MySqlConnection($server, 12, static fn(): OpenConnection => self::witness($sent));

        self::failureOf(static fn() => $connection->run(self::WRITE));

        self::assertCount(0, $sent);
    }

    public function testKeepsTheConnectionOfAnotherMachine(): void
    {
        $sent = new ArrayObject();
        $server = self::server(static fn() => throw new SqlError('HY000', 'MySQL server has gone away', 2006));
        $connection = new MySqlConnection($server, 0, static fn(): OpenConnection => self::witness($sent, 'other'));

        self::failureOf(static fn() => $connection->run(self::WRITE));

        self::assertCount(0, $sent);
    }

    public function testKeepsTheFirstFailureWhenTheServerRefusesAnotherConnection(): void
    {
        $logs = Reader::ofTheLogs();
        $lost = new SqlError('HY000', 'MySQL server has gone away', 2006);
        $server = self::server(static fn() => throw $lost);
        $connection = new MySqlConnection($server, 0, static fn() => throw new SqlError('HY000', 'Timed out', 2002));

        self::assertSame($lost, self::failureOf(static fn() => $connection->run(self::WRITE)));
        self::assertSame([SqlError::class], array_column($logs->lines(), 'exception.type'));
    }

    /** @param Closure(): void $run */
    private static function server(Closure $run): OpenConnection
    {
        $server = self::createStub(OpenConnection::class);
        $server->method('query')->willReturn(new Result([['42']], 1));
        $server->method('run')->willReturnCallback($run);

        return $server;
    }

    /** @param ArrayObject<int, string> $sent */
    private static function witness(ArrayObject $sent, string $machine = '42'): OpenConnection
    {
        $another = self::createStub(OpenConnection::class);
        $another->method('run')->willReturnCallback($sent->append(...));
        $another->method('query')->willReturn(new Result([[$machine]], 1));

        return $another;
    }

    /** @param Closure(): mixed $work */
    private static function failureOf(Closure $work): DatabaseError|SqlError|null
    {
        try {
            $work();
        } catch (DatabaseError|SqlError $failure) {
            return $failure;
        }

        return null;
    }
}
