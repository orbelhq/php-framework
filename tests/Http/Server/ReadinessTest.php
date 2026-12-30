<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Server\Readiness;
use Orbel\Observability\Metrics;
use Orbel\Persistence\Connection;
use Orbel\Persistence\DatabaseCheck;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Migration\Migrations;
use Orbel\Routing\Route;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReadinessTest extends TestCase
{
    #[TestDox('Answers $status when the tables are there: $isMigrated')]
    #[TestWith([true, 204])]
    #[TestWith([false, 503])]
    public function testIsReadyOnceTheTablesAreThere(bool $isMigrated, int $status): void
    {
        $base = $isMigrated ? TestDatabase::withCrates('sqlite:') : TestDatabase::empty('sqlite:');
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201);

        self::assertSame($status, new Site($route, $base)->call('GET /health/ready')->response->status);
    }

    public function testIsNotReadyWhenTheDatabaseDoesNotAnswer(): void
    {
        $reader = Reader::ofTheLogs();
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201);

        $outcome = new Site($route, TestDatabase::unreachable())->call('GET /health/ready');

        self::assertSame([503, 'service_unavailable'], [$outcome->response->status, $outcome->response->errorCode]);
        self::assertSame(['exception'], array_column($reader->lines(), 'event.name'));
    }

    public function testIsNotReadyWithADatabaseThatCanLoseAWrite(): void
    {
        $reader = Reader::ofTheLogs();
        $base = TestDatabase::withCrates('sqlite:');
        $migrations = Migrations::of($base->connection, TestDatabase::folder());
        $engine = self::createStub(Engine::class);
        $engine->method('unsafeReason')->willReturn('fsync is off');
        $check = new DatabaseCheck(new Connection($engine, Metrics::ofTheProgram()), $base->readSide, $migrations);

        $answer = new Readiness($check, null)->answer();

        self::assertSame(503, $answer->status);
        self::assertStringContainsString('fsync is off', $reader->text());
    }

    public function testIsNotReadyWhenTheFileOfTheDatabaseIsNotThere(): void
    {
        Reader::ofTheLogs();
        $base = TestDatabase::empty('sqlite:');
        unlink(substr($base->address, strlen('sqlite:')));
        $route = static fn(): Route => Route::post('/v1/books', AddBook::class, 201);

        self::assertSame(503, new Site($route, $base)->call('GET /health/ready')->response->status);
    }
}
