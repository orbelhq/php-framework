<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Connection;

use LogicException;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Persistence\Connection\Connection;
use Orbel\Persistence\Connection\ServerCheck;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Engine\OpenConnection;
use Orbel\Persistence\Engine\UnsupportedServer;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ServerCheckTest extends TestCase
{
    public function testRefusesAServerThatLosesWhatItStored(): void
    {
        $engine = self::createStub(Engine::class);
        $engine->method('open')->willReturn(self::createStub(OpenConnection::class));
        $engine->method('unsafeReason')->willReturn('fsync is off');

        $this->expectExceptionObject(new LogicException('This database cannot be used: fsync is off.'));

        new ServerCheck(new Connection($engine, Metrics::ofTheProgram()))->refuseUnsafe();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSeesAnAccountThatCanDeleteATable(string $server): void
    {
        $connection = TestDatabase::withCrates($server)->connection;

        self::assertSame($connection->engine->name() !== 'sqlite', new ServerCheck($connection)->canDropTables());
    }

    public function testSaysFirstThatAServerIsNotSupported(): void
    {
        $engine = self::createStub(Engine::class);
        $engine->method('open')->willReturn(self::createStub(OpenConnection::class));
        $engine->method('unsupportedReason')->willReturn('it is too old');
        $engine->method('unsafeReason')->willReturn('fsync is off');

        $this->expectExceptionObject(new UnsupportedServer('it is too old'));

        new ServerCheck(new Connection($engine, Metrics::ofTheProgram()))->refuseUnsafe();
    }
}
