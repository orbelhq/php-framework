<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use LogicException;
use Orbel\Application\Caller;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement;
use Orbel\Security\ChosenSessionStore;
use Orbel\Security\SessionFactory;
use Orbel\Security\SessionLimits;
use Orbel\Security\SessionStart;
use Orbel\Tests\Clock\MovingClock;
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

    private static function open(TestDatabase $base, string $action): void
    {
        $clock = new MovingClock();
        [$transaction, $reads] = [$base->transaction, $base->readSide];
        $store = new ChosenSessionStore($transaction, $reads, 'database');
        $store->note();
        $limits = new SessionLimits(2, 3);
        $factory = new SessionFactory($transaction, $reads, $clock, $limits, $store, null, null);
        $sessions = $factory->sessionsFor($action, null);
        $base->transaction->run(static fn() => $sessions->start(new Caller($clock->now()), new SessionStart('ada')));
    }
}
