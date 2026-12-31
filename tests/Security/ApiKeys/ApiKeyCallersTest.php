<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Clock\SystemClock;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Security\ApiKeys\ApiKeyCallers;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\Program;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ApiKeyCallersTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKnowsTheUserWhoGaveTheKey(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $key = $site->createKey($site->signIn('ada'));

        self::assertSame(['ada', 'tom'], [$site->profile($key), $site->profile($site->signIn('tom'))]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAKeyThatIsOver(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $key = $site->createKey($site->signIn('ada'));
        $site->database->prepare("UPDATE api_keys SET expires_at = '{$site->database->hoursAgo(1)}'");

        self::assertSame('unauthenticated', $site->profile($key));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWritesTheLastUseOncePerHour(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $key = $site->createKey($site->signIn('ada'));
        $isAt = static fn(string $time): bool
            => $site->values("SELECT id AS value FROM api_keys WHERE last_used_at = '{$time}'") !== [];
        $site->profile($key);
        self::assertSame([], $site->values('SELECT id AS value FROM api_keys WHERE last_used_at IS NULL'));

        $hourAgo = $site->database->hoursAgo(1);
        $site->database->prepare("UPDATE api_keys SET last_used_at = '{$hourAgo}'");
        $site->profile($key);
        self::assertFalse($isAt($hourAgo));
    }

    public function testKeepsARecentUse(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));
        $site->profile($key);
        $lastUse = 'SELECT last_used_at AS value FROM api_keys';
        $first = $site->values($lastUse);
        usleep(2_000);

        $site->profile($key);

        self::assertSame($first, $site->values($lastUse));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheUseThatAnotherRequestJustWrote(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        KeySite::addKeys($base, 1);
        $callers = new ApiKeyCallers($base->readSide, $base->transaction);
        $neverUsed = new Program(ApiKeys::class, '1');
        $now = new SystemClock()->now();

        $callers->noteUse($neverUsed, $now);
        $callers->noteUse($neverUsed, $now->modify('+59 minutes'));

        $uses = array_map(
            static fn(Row $key): string => $key->time('last_used_at')->format('U'),
            $base->readSide->rows(Statement::of('SELECT last_used_at FROM api_keys', [])),
        );
        self::assertSame([$now->format('U')], $uses);
    }

    public function testAnswersEvenWhenTheUseCannotBeWritten(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));
        $site->database->prepare(
            "CREATE TRIGGER full BEFORE UPDATE ON api_keys BEGIN SELECT RAISE(ABORT, 'The disk is full'); END",
        );
        $logs = Reader::ofTheLogs();

        self::assertSame('ada', $site->profile($key));
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }

    public function testOpensOnlyTheRoutesThatAcceptAKey(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));
        $logs = Reader::ofTheLogs();

        $refused = $site->call('GET /v1/private-profiles/current', token: $key);

        self::assertSame([403, 'caller_not_accepted'], [$refused->status, $refused->errorCode]);
        self::assertSame(['authz_fail'], array_column($logs->lines(), 'event.name'));
        self::assertSame([], $site->values('SELECT id AS value FROM api_keys WHERE last_used_at IS NOT NULL'));
    }

    public function testStillAsksTheGuardsOfTheRoute(): void
    {
        $site = KeySite::inMemory();
        $refused = $site->call('POST /v1/admin-greetings', '{}', $site->createKey($site->signIn('ada')));

        self::assertSame([403, 'forbidden'], [$refused->status, $refused->errorCode]);
    }

    /** `POST /v1/users` is public. */
    public function testIsIgnoredOnAPublicRoute(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn('ada'));

        self::assertSame(201, $site->call('POST /v1/users', '{"role":"seller"}', $key)->status);
        self::assertSame([], $site->values('SELECT id AS value FROM api_keys WHERE last_used_at IS NOT NULL'));
    }

    public function testCountsTheRequestsOfEachKeyApart(): void
    {
        apcu_clear_cache();
        $site = new KeySite(TestDatabase::empty('sqlite:'), requestsPerMinute: '3');
        $token = $site->signIn('ada');
        [$one, $other] = [$site->createKey($token), $site->createKey($token)];

        $answers = array_map(static fn(): string => $site->profile($one), range(1, 7));

        self::assertContains('too_many_requests', $answers);
        self::assertSame(['ada', 'ada'], [$site->profile($other), $site->profile($token)]);
    }
}
