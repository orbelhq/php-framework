<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Security\AccountParts;
use Orbel\Security\Session\ChosenSessionStore;
use Orbel\Security\Session\SessionFactory;
use Orbel\Security\Session\SessionLimits;
use Orbel\Security\SessionStart;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Composition\Badges;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;

final class SessionFactoryTest extends TestCase
{
    public function testStoresHowSomebodySignedIn(): void
    {
        $base = TestDatabase::withCrates('sqlite:');

        self::open($base, 'Accounts\Badges\Application\SignInWithBadge');

        $rows = $base->transaction->run(
            static fn(): array => $base->transaction->rows(Statement::of('SELECT method FROM user_sessions', [])),
        );

        self::assertSame(['badge'], array_map(static fn(Row $row): string => $row->text('method'), $rows));
    }

    public function testRefusesToOpenASessionInAnActionWithAnotherName(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is named SignIn, or SignInWith…');

        self::open(TestDatabase::withCrates('sqlite:'), 'Accounts\Badges\Application\OpenDoor');
    }

    public function testEndsThePasskeysWithANewPasswordOnly(): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        [$pins, $passkeys] = [new Badges(), new Badges()];
        $sessions = self::factory($base, new MovingClock())
            ->sessionsFor('Shop\ChangeAccount', null, new AccountParts([$pins], [$passkeys]));

        $base->transaction->run(static fn() => $sessions->endAll('ada'));
        self::assertSame([['ada'], []], [$pins->revoked, $passkeys->revoked]);
        $base->transaction->run(static fn() => $sessions->endAllForNewPassword('ada'));
        self::assertSame([['ada', 'ada'], ['ada']], [$pins->revoked, $passkeys->revoked]);
    }

    private static function open(TestDatabase $base, string $action): void
    {
        $clock = new MovingClock();
        $sessions = self::factory($base, $clock)->sessionsFor($action, null, new AccountParts());
        $base->transaction->run(static fn() => $sessions->start(new Caller($clock->now()), new SessionStart('ada')));
    }

    private static function factory(TestDatabase $base, MovingClock $clock): SessionFactory
    {
        [$transaction, $reads] = [$base->transaction, $base->readSide];
        $store = new ChosenSessionStore($transaction, $reads, 'database');
        $store->note();

        return new SessionFactory($transaction, $reads, $clock, new SessionLimits(2, 3), $store, null, null);
    }
}
