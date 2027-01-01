<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use LogicException;
use Orbel\Persistence\Connection\DatabaseUrl;
use Orbel\Persistence\Engine\MySql;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\Result;
use Orbel\Persistence\Engine\SqlError;
use Orbel\Persistence\Failure;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MySqlTest extends TestCase
{
    #[TestDox('Reads the error $number as $failure')]
    #[TestWith([1062, Failure::Duplicate])]
    #[TestWith([1213, Failure::Deadlock])]
    #[TestWith([1525, Failure::WrongValue])]
    #[TestWith([1205, Failure::LockTimeout])]
    #[TestWith([2006, Failure::ConnectionLost])]
    #[TestWith([1146, Failure::MissingTable])]
    public function testKnowsWhyAStatementFailed(int $number, Failure $failure): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'mysql://ann@db/shop', []);

        self::assertSame($failure, $engine->failure(new SqlError('HY000', 'It failed.', $number)));
    }

    #[TestDox('Can answer later after $sentence: $isTemporary')]
    #[TestWith([2002, 'Connection refused', true])]
    #[TestWith([2002, 'Cannot connect to MySQL using SSL', false])]
    #[TestWith([1040, 'Too many connections', true])]
    #[TestWith([1045, 'Access denied for user', false])]
    public function testKnowsWhetherAServerCanAnswerLater(int $number, string $sentence, bool $isTemporary): void
    {
        $engine = DatabaseUrl::engine('DATABASE_URL', 'mysql://ann@db/shop', []);

        self::assertSame($isTemporary, $engine->isTemporary(new SqlError('HY000', $sentence, $number)));
    }

    public function testLeavesAServerThatAcceptsThenNeverAnswers(): void
    {
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($silent);
        $url = 'mysql://ann:pw@' . stream_socket_get_name($silent, remote: false) . '/crates';
        $engine = DatabaseUrl::engine('DATABASE_URL', $url, [])->withStatementLimit(1);
        $start = hrtime(true);

        try {
            $engine->open();
            self::fail('It waited for a server that says nothing.');
        } catch (SqlError) {
            self::assertLessThan(4.0, (hrtime(true) - $start) / 1e9);
        }
    }

    public function testRefusesMariaDb(): void
    {
        $this->expectExceptionObject(
            new LogicException('This database cannot be used: MariaDB is not MySQL (D11).'),
        );

        MySql::refuseMariaDb('5.5.5-11.4.2-MariaDB-ubu2404');
    }

    public function testDoesNotMigrateDuringAnotherMigrate(): void
    {
        $server = self::createStub(OpenConnection::class);
        $server->method('query')->willReturn(new Result([['0']], 1));
        $engine = DatabaseUrl::engine('DATABASE_URL', 'mysql://ann@db/shop', []);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Another migrate has been running for an hour.');

        $engine->migrate($server, static fn() => self::fail('It started.'));
    }
}
