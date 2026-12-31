<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ListSessionsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsTheSessionsOfTheCaller(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada', 'tom');
        $site->signIn('ada', 'phone');
        $site->signIn('tom', 'tablet');

        $shown = $site->sessions($site->signIn('ada'));

        self::assertEqualsCanonicalizing([['phone', false], [null, true]], array_map(
            static fn(array $one): array => [$one['deviceName'] ?? null, $one['isCurrent'] ?? null],
            $shown,
        ));
        self::assertSame(
            ['id', 'deviceName', 'method', 'createdAt', 'expiresAt', 'isCurrent'],
            array_keys($shown[0] ?? []),
        );
    }

    public function testShowsOnePageAtATime(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $site->signIn('ada', 'phone');
        $token = $site->signIn('ada', 'computer');

        [$first, $cursor] = $site->page('limit=1', $token);
        [$second, $end] = $site->page("limit=1&cursor={$cursor}", $token);

        self::assertEqualsCanonicalizing(['phone', 'computer'], array_column([...$first, ...$second], 'deviceName'));
        self::assertSame([1, 1, ''], [count($first), count($second), $end]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testHidesTheSessionsThatMovedAwayThenCameBack(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->fill(1);

        $counter->moveTo('redis');
        $counter->moveTo('database');

        self::assertSame([0, 1], $counter->countList());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsASessionOpenedAtTheMomentOfTheMove(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->fill(1);

        $counter->change("UPDATE session_store SET since = '2026-12-29 09:00:00'");

        self::assertSame([1, 1], $counter->countList());
    }

    public function testSaysWhichActionOpenedASession(): void
    {
        $site = AccountSite::withBadges();
        $token = AccountSite::token($site->call('POST /v1/badge-sessions', '{"badge":"ada"}'));

        self::assertSame(['badge'], array_column($site->sessions($token), 'method'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksOneQuestionForManySessions(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->fill(10);
        self::assertSame([10, 1], $counter->countList());

        $counter->fill(1_000);

        self::assertSame([100, 1], $counter->countList());
    }

    public function testIsOnlyForASignedInUser(): void
    {
        self::assertSame(401, AccountSite::withUsers('sqlite:')->status('GET /v1/sessions', str_repeat('a', 43)));
    }
}
