<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\SignIn;

use Orbel\Application\Caller;
use Orbel\Security\SessionStart;
use Orbel\Security\WrongCredentials;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\Session\SessionCounter;
use Orbel\Tests\Security\Users;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NewPasswordsTest extends TestCase
{
    /** A thief can have a session, or a request on its way, when its owner chooses a password. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testPutsEverybodyElseOut(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server), new Users());
        [$thief, $earlier] = [$counter->signIn('ada')->token, new Caller($counter->clock->now(), 'ada')];
        $counter->clock->advance('1 second');

        $owner = $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'))->token;

        self::assertSame(['', 'ada'], [$counter->holder($thief), $counter->holder($owner)]);
        $this->expectException(WrongCredentials::class);
        $counter->refuseEarlierRequest($earlier);
    }

    public function testPutsEverybodyElseOutOfRedis(): void
    {
        $counter = SessionCounter::inRedis(TestDatabase::withCrates('sqlite:'), TestRedis::empty(), new Users());
        $thief = $counter->signIn('ada')->token;
        $counter->clock->advance('1 second');

        $owner = $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'))->token;

        self::assertSame(['', 'ada'], [$counter->holder($thief), $counter->holder($owner)]);
    }

    public function testChangesThePasswordInTheTransactionOfTheSession(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $isOpen = false;
        $users = new Users(static function () use ($base, &$isOpen): void {
            $isOpen = $base->transaction->isOpen;
        });

        SessionCounter::on($base, $users)->open(new SessionStart('ada', newPasswordHash: 'new hash'));

        self::assertTrue($isOpen);
    }

    public function testOpensNoSessionWhenThePasswordIsNotSaved(): void
    {
        $users = new Users(static fn(): never => throw new RuntimeException('not saved'));
        $counter = SessionCounter::on(TestDatabase::withCrates('sqlite:'), $users);

        try {
            $counter->open(new SessionStart('ada', newPasswordHash: 'new hash'));
            self::fail('The session opened.');
        } catch (RuntimeException) {
            self::assertSame([], $counter->values('SELECT user_id AS value FROM user_sessions'));
        }
    }
}
