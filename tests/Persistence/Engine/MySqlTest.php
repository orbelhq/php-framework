<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Engine;

use LogicException;
use Orbel\Persistence\DatabaseUrl;
use Orbel\Persistence\Engine\MySql;
use Orbel\Persistence\Failure;
use Orbel\Tests\Persistence\Refusal;
use PDO;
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

        self::assertSame($failure, $engine->failure(Refusal::ofMySql($number)));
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
        $server = self::createStub(PDO::class);
        $server->method('query')->willReturn(new PDO('sqlite::memory:')->query("SELECT '0'"));
        $engine = DatabaseUrl::engine('DATABASE_URL', 'mysql://ann@db/shop', []);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Another migrate has been running for an hour.');

        $engine->migrate($server, static fn() => self::fail('It started.'));
    }
}
