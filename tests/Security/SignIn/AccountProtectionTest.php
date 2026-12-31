<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use LogicException;
use Orbel\Security\SignIn\AccountProtected;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\SignInAttempts;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class AccountProtectionTest extends TestCase
{
    private const string HOME = '203.0.113.7';

    private const string ELSEWHERE = '203.0.113.8';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testStopsEverybodyAfterAHundredWrongPasswords(string $server): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates($server));

        $attempts->fail(100);

        self::assertSame(AccountProtected::class, $attempts->succeed(self::ELSEWHERE));
    }

    public function testAcceptsTheHundredthTry(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));

        $attempts->fail(99);

        self::assertSame('signed in', $attempts->succeed(self::ELSEWHERE));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLetsAUserInFromAKnownPlace(string $server): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates($server));
        $attempts->succeed(self::HOME);
        $attempts->fail(100);

        $atHome = $attempts->succeed(self::HOME);

        self::assertSame(['signed in', AccountProtected::class], [$atHome, $attempts->succeed(self::ELSEWHERE)]);
    }

    public function testLetsAUserInFromThePlaceWhereItsMailboxWasProved(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->proveMailbox('Ada@example.com', self::HOME);
        $attempts->fail(100);

        self::assertSame('signed in', $attempts->succeed(self::HOME));
    }

    public function testCountsOnlyTheWrongPasswords(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->fail(99);

        $attempts->end(self::HOME, static fn(): never => throw new LogicException('The user is suspended.'));
        $attempts->succeed(self::HOME);

        self::assertSame('signed in', $attempts->succeed(self::ELSEWHERE));
    }

    public function testCountsTheTriesThatAreNotFinished(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->fail(99);

        $second = $attempts->end(self::HOME, static fn(): string => $attempts->succeed(self::ELSEWHERE));

        self::assertSame(AccountProtected::class, $second);
    }

    public function testStartsAgainAfterADay(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->fail(100);

        $attempts->clock->advance('24 hours');

        self::assertSame('signed in', $attempts->succeed(self::ELSEWHERE));
    }

    public function testCountsThirtyDaysFromTheLastSignIn(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->succeed(self::HOME);
        $attempts->clock->advance('29 days');
        $attempts->succeed(self::HOME);
        $attempts->clock->advance('29 days');
        $attempts->fail(100);

        self::assertSame('signed in', $attempts->succeed(self::HOME));
    }

    public function testTakesNothingBackFromTheNextDay(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->fail(1);
        $attempts->clock->advance('23 hours');

        $attempts->end(self::HOME, static function () use ($attempts): string {
            $attempts->clock->advance('2 hours');
            $attempts->fail(100);

            return 'signed in';
        });

        self::assertSame(AccountProtected::class, $attempts->succeed(self::ELSEWHERE));
    }

    public function testForgetsAPlaceAfterThirtyDays(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $attempts->succeed(self::HOME);
        $attempts->clock->advance('29 days');
        $attempts->succeed(self::ELSEWHERE);
        $attempts->clock->advance('1 day');
        $attempts->fail(100);

        self::assertSame(
            [AccountProtected::class, 'signed in'],
            [$attempts->succeed(self::HOME), $attempts->succeed(self::ELSEWHERE)],
        );
    }

    public function testSaysAWrongPasswordInTheLogsWithoutTheUser(): void
    {
        $attempts = new SignInAttempts(TestDatabase::withCrates('sqlite:'));
        $logs = Reader::ofTheLogs();

        $attempts->fail(1);

        $line = $logs->lines()[0] ?? [];
        self::assertSame(
            ['authn_login_fail', 'warn', '198.51.100.1'],
            [$line['event.name'] ?? '', $line['level'] ?? '', $line['client.address'] ?? ''],
        );
        self::assertStringNotContainsString('ada', serialize($line));
    }

    public function testKeepsTheAnswerWhenTheDatabaseStops(): void
    {
        $database = TestDatabase::withCrates('sqlite:');
        $attempts = new SignInAttempts($database);
        $logs = Reader::ofTheLogs();

        $answer = $attempts->end(self::HOME, static function () use ($database): string {
            $database->prepare('DROP TABLE rate_limits');

            return 'signed in';
        });

        self::assertSame('signed in', $answer);
        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }
}
