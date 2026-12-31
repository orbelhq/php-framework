<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Security\Session\SqlSessions;
use Orbel\Security\SessionStart;
use Orbel\Security\WrongCredentials;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\Session\SessionCounter;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SessionsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionThatEnds(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));

        $session = $counter->signIn('ada');

        self::assertSame('ada', $counter->holder($session->token));
        self::assertEquals($counter->clock->now()->modify('+2 days'), $session->expiresAt);
        $counter->clock->advance('2 days');
        self::assertSame('', $counter->holder($session->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNamesTheOpenSessionsOfAUser(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->signIn('ada');
        $counter->clock->advance('1 day');
        $last = $counter->signIn('ada')->token;
        $counter->signIn('tom');
        $counter->clock->advance('1 day');

        self::assertSame([hash('sha256', $last)], $counter->stored->openOf('ada', $counter->clock->now()));
    }

    public function testDrawsATokenOf256Bits(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));
        [$one, $other] = [$counter->signIn('ada')->token, $counter->signIn('ada')->token];

        self::assertSame(32, strlen((string) base64_decode(strtr($one, '-_', '+/'), true)));
        self::assertNotSame($one, $other);
    }

    public function testStoresOnlyTheHashOfAToken(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));
        $token = $counter->signIn('ada')->token;

        self::assertSame([hash('sha256', $token)], $counter->values('SELECT token_hash AS value FROM user_sessions'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheOldestSessionBeyondTheLimit(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $other = $counter->signIn('tom')->token;
        $tokens = [];

        foreach (range(1, 4) as $number) {
            usleep(2_000);
            $tokens[$number] = $counter->signIn('ada')->token;
        }

        $holders = array_map($counter->holder(...), [...$tokens, $other]);

        self::assertSame(['', 'ada', 'ada', 'ada', 'tom'], $holders);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheNewSessionWhateverTheTimeOfTheOthers(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->fill(3);
        $counter->change("UPDATE user_sessions SET created_at = '2099-12-29 09:00:00'");

        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesOldSessionsAway(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $counter = SessionCounter::on($base);
        $counter->signIn('tom');
        $counter->change("UPDATE user_sessions SET expires_at = '2026-01-01 00:00:00'");
        $counter->signIn('ada');
        $counter->change("UPDATE user_sessions SET expires_at = '2099-01-01 00:00:00' WHERE user_id = 'ada'");

        SqlSessions::oldRows()->removeBatch($base->transaction);

        self::assertSame(['ada'], $counter->values('SELECT user_id AS value FROM user_sessions'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsAllTheSessionsOfAUser(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $tokens = [$counter->signIn('ada')->token, $counter->signIn('ada')->token, $counter->signIn('tom')->token];

        $counter->endAll('ada');

        self::assertSame(['', '', 'tom'], array_map($counter->holder(...), $tokens));
        $counter->clock->advance('1 second');
        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsNothingWhenTheActionFails(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $token = $counter->signIn('ada')->token;

        try {
            $counter->endAll('ada', static fn() => throw new RuntimeException('The action fails.'));
        } catch (RuntimeException) {
            self::assertSame('ada', $counter->holder($token));
        }

        self::assertSame('ada', $counter->holder($counter->signIn('ada')->token));
    }

    public function testSaysInTheLogsWhatWasStored(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));
        $logs = Reader::ofTheLogs();

        $counter->signIn('ada');
        $counter->endAll('ada');

        self::assertSame(
            ['authn_login_success', 'authn_token_created', 'authn_token_revoked'],
            array_column($logs->lines(), 'event.name'),
        );
    }

    public function testChangesThePasswordWhenTheSessionOpens(): void
    {
        $users = new Users();
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'), $users);

        $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'));

        self::assertSame(['ada' => 'new hash'], $users->passwords);
    }

    public function testNotesThePasswordThatChangesWithTheSession(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'), new Users());
        $logs = Reader::ofTheLogs();

        $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'));

        $users = array_column($logs->lines(), 'user.id', 'event.name');
        self::assertSame('ada', $users['authn_password_change'] ?? null);
    }

    public function testChangesNoPasswordWithoutANewOne(): void
    {
        $users = new Users();

        SessionCounter::on(TestDatabase::withCrates('sqlite:'), $users)->signIn('ada');

        self::assertSame([], $users->passwords);
    }

    public function testChangesNoPasswordWhenTheSessionIsRefused(): void
    {
        $users = new Users();
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'), $users);
        $caller = $counter->caller();
        $counter->endAll('ada');
        $counter->clock->advance('1 second');

        try {
            $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'), $caller);
            self::fail('The session opened.');
        } catch (WrongCredentials) {
            self::assertSame([], $users->passwords);
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAChangeAskedBeforeTheEndOfAll(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $caller = new Caller($counter->clock->now(), 'ada');
        $counter->clock->advance('1 second');
        $counter->onAnotherServer()->endAll('ada');

        $this->expectException(WrongCredentials::class);

        $counter->refuseEarlierRequest($caller);
    }

    public function testAcceptsAChangeAskedAfterTheEndOfAll(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));
        $counter->endAll('ada');
        $counter->clock->advance('1 second');

        $this->expectNotToPerformAssertions();

        $counter->refuseEarlierRequest(new Caller($counter->clock->now(), 'ada'));
    }

    public function testAsksForTheClassThatSavesTheNewPassword(): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Write a class that implements UserProvider');

        $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'));
    }
}
