<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use APCUIterator;
use DateTimeImmutable;
use Orbel\Persistence\Statement\Statement;
use Orbel\Security\Limits\Servers;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ServersTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShareALimit(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        self::countAsAnotherServer($database);
        self::countAsAnotherServer($database);
        self::countAsAnotherServer($database);

        self::assertSame(200, new Servers($database->transaction)->shareOf(600));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testForgetTheOneThatStopped(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        $database->prepare(
            "INSERT INTO rate_limits (name, total, ends_at) VALUES ('server-1', 1, '2026-01-01 00:00:00')",
        );
        self::countAsAnotherServer($database);

        self::assertSame(600, new Servers($database->transaction)->shareOf(600));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testCountOneServerOnceWhenItComesBack(string $server): void
    {
        $servers = new Servers(TestDatabase::withCrates($server)->transaction);
        $servers->refresh();
        self::refreshAgain($servers);

        self::assertSame(600, $servers->shareOf(600));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRememberTheOthersWhenTheDatabaseDidNotAnswerForAWhile(string $server): void
    {
        $database = TestDatabase::withCrates($server);
        self::countAsAnotherServer($database);
        self::countAsAnotherServer($database);
        $servers = new Servers($database->transaction);
        $database->prepare("UPDATE rate_limits SET ends_at = '2026-01-01 00:00:00'");

        self::refreshAgain($servers);
        $afterTheWait = $servers->shareOf(600);
        self::refreshAgain($servers);

        self::assertSame([300, 600], [$afterTheWait, $servers->shareOf(600)]);
    }

    public function testAreCountedAgainAfterEightSeconds(): void
    {
        new Servers(TestDatabase::withCrates('sqlite:')->transaction)->refresh();

        $entries = iterator_to_array(new APCUIterator('/are-counted/', APC_ITER_TTL), preserve_keys: false);

        self::assertSame([['ttl' => 8]], $entries);
    }

    public function testCountAServerForThirtySeconds(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $before = new DateTimeImmutable('29 seconds');
        self::countAsAnotherServer($database);

        $rows = $database->readSide->rows(Statement::of('SELECT ends_at FROM rate_limits', []));
        $end = array_first($rows)?->time('ends_at');

        self::assertTrue($before < $end && $end < new DateTimeImmutable('31 seconds'));
    }

    public function testDoNotCountTheCallersOfALimit(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $name = hash('sha256', 'ada');
        $values = "('{$name}', 1, '2099-01-01 00:00:00'), ('ffffffff', 1, '2099-01-01 00:00:00')";
        $database->prepare("INSERT INTO rate_limits (name, total, ends_at) VALUES {$values}");
        self::countAsAnotherServer($database);

        self::assertSame(600, new Servers($database->transaction)->shareOf(600));
    }

    public function testAreCountedOnceForAllTheRequestsOfEightSeconds(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        new Servers($database->transaction)->refresh();
        $database->prepare('DELETE FROM rate_limits');

        new Servers($database->again()->transaction)->refresh();

        self::assertSame([], $database->readSide->rows(Statement::of('SELECT name FROM rate_limits', [])));
    }

    public function testKeepTheLastCountWhenTheDatabaseDoesNotAnswer(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        self::countAsAnotherServer($database);
        self::countAsAnotherServer($database);
        $logs = Reader::ofTheLogs();

        $servers = new Servers(TestDatabase::unreachable()->transaction);
        self::refreshAgain($servers);

        self::assertSame(300, $servers->shareOf(600));
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    #[TestWith([1, 1], 'less than the servers')]
    #[TestWith([5, 2], 'a number that cannot be shared')]
    public function testLeaveAtLeastOneRequestToEach(int $requests, int $share): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        self::countAsAnotherServer($database);
        self::countAsAnotherServer($database);

        self::assertSame($share, new Servers($database->transaction)->shareOf($requests));
    }

    private static function refreshAgain(Servers $servers): void
    {
        apcu_delete('orbel:servers-are-counted');
        $servers->refresh();
    }

    /** Another server has another memory. */
    private static function countAsAnotherServer(TestDatabase $database): void
    {
        apcu_clear_cache();
        new Servers($database->again()->transaction)->refresh();
    }
}
