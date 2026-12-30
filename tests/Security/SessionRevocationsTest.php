<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use DateTimeImmutable;
use Orbel\Security\RevocationUnfinished;
use Orbel\Security\SessionRevocations;
use Orbel\Security\SessionStart;
use Orbel\Security\WrongCredentials;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SessionRevocationsTest extends TestCase
{
    /** It read the old password, then took time to verify it. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNothingForARequestThatBeganBeforeTheEndOfAll(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $caller = $counter->caller();
        $counter->clock->advance('1 second');
        $counter->onAnotherServer()->endAll('ada');

        $this->expectException(WrongCredentials::class);

        $counter->signIn('ada', $caller);
    }

    /** It can still read the old password there. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNothingForARequestThatBeganJustBeforeTheChangeWasStored(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        [$caller, $start] = [$counter->caller(), 0];
        $counter->onAnotherServer()->endAll('ada', static function () use (&$start): void {
            usleep(100_000);
            $start = hrtime(true);
            usleep(100_000);
        });
        $counter->clock->advance(intdiv(hrtime(true) - $start, 1_000) . ' microseconds');

        $this->expectException(WrongCredentials::class);

        $counter->signIn('ada', $caller);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNothingForAnEarlierRequestOnABusyServer(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $caller = $counter->caller();
        $counter->onAnotherServer()->endAll('ada');
        $counter->clock->advance('50 milliseconds');
        $counter->clock->stopAroundNextRead(200);

        $this->expectException(WrongCredentials::class);

        $counter->signIn('ada', $caller);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNothingWhenTheProgramWasKilledJustAfterTheChange(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $token = $counter->signIn('ada')->token;
        $counter->endAllInAProgramThatIsKilled('ada');

        self::assertSame('', $counter->holder($token));
        $this->expectException(RevocationUnfinished::class);

        $counter->signIn('ada');
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensAgainSixMinutesAfterAProgramWasKilled(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->endAllInAProgramThatIsKilled('ada');
        $end = $counter->values('SELECT revoked_at AS value FROM session_revocations')[0] ?? '';
        $minutes = (new DateTimeImmutable("{$end} UTC")->getTimestamp() - time()) / 60;

        self::assertEqualsWithDelta(6, $minutes, 0.5);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTakesARevocationAwayADayAfterIt(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $counter = SessionCounter::on($base);
        $counter->change("INSERT INTO session_revocations VALUES ('tom', '{$base->hoursAgo(25)}')");
        $counter->change("INSERT INTO session_revocations VALUES ('ada', '{$base->hoursAgo(23)}')");

        SessionRevocations::oldRows()->removeBatch($base->transaction);

        self::assertSame(['ada'], $counter->values('SELECT user_id AS value FROM session_revocations'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionInTheActionThatEndedTheOthers(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        [$caller, $before] = [$counter->caller(), $counter->signIn('ada')];
        $new = null;

        $counter->endAll('ada', static function () use ($counter, $caller, &$new): void {
            $new = $counter->sessions->start($caller, new SessionStart('ada'));
        });

        self::assertSame(['', 'ada'], [$counter->holder($before->token), $counter->holder($new->token ?? '')]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionRightAfterTheEndOfAll(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));

        foreach (range(1, 20) as $time) {
            $counter->endAll('ada');
            self::assertSame('ada', $counter->holder($counter->signIn('ada')->token), "Time {$time}");
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionRightAfterTheEndOfAllOnABusyServer(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $counter->endAll('ada');
        $caller = $counter->caller();
        $counter->clock->stopAroundNextRead(50);

        self::assertSame('ada', $counter->holder($counter->signIn('ada', $caller)->token));
    }

    /** Another server only knows what is stored. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionOnAnotherServerAfterTwoEnds(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));

        $counter->endAll('ada');
        $counter->endAll('ada');

        self::assertSame('ada', $counter->holder($counter->onAnotherServer()->signIn('ada')->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionOnAnotherServerAfterAnEndThatFailed(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));

        try {
            $counter->endAll('ada', static fn() => throw new RuntimeException('The action fails.'));
        } catch (RuntimeException) {
            $counter->endAll('ada');
        }

        self::assertSame('ada', $counter->holder($counter->onAnotherServer()->signIn('ada')->token));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensASessionInAnActionThatEndedTheOthersTwice(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        [$caller, $new] = [$counter->caller(), null];

        $counter->endAll('ada', static function () use ($counter, $caller, &$new): void {
            $counter->sessions->endAll('ada');
            $new = $counter->sessions->start($caller, new SessionStart('ada'));
        });

        self::assertSame('ada', $counter->holder($new->token ?? ''));
    }

    /** Its transaction still sees the moment before the other server opened a session. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsASessionThatOpensDuringASerializableAction(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $other = $counter->onAnotherServer();
        $tokens = [];

        $counter->serializably(static function () use ($counter, $other, $server, &$tokens): void {
            if ($tokens === [] && $server !== 'sqlite:') {
                $counter->read();
                $tokens[] = $other->signIn('ada')->token;
            }

            $counter->sessions->endAll('ada');
        });

        self::assertSame('', implode('', array_map($counter->holder(...), $tokens)));
    }

    /** It read the old password at a moment when nothing was ended. */
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testOpensNothingInASerializableActionThatDoesNotSeeTheEndOfAll(string $server): void
    {
        $counter = SessionCounter::on(TestDatabase::withCrates($server));
        $caller = $counter->caller();
        $other = $counter->onAnotherServer();
        $isEnded = $server === 'sqlite:' && self::ended($other);
        $counter->clock->advance('1 second');

        $this->expectException(WrongCredentials::class);

        $counter->serializably(static function () use ($counter, $caller, $other, &$isEnded): void {
            if (!$isEnded) {
                $counter->read();
                $isEnded = self::ended($other);
            }

            $counter->sessions->start($caller, new SessionStart('ada'));
        });
    }

    /** SQLite lets only one transaction write at a time. */
    private static function ended(SessionCounter $counter): bool
    {
        $counter->endAll('ada');

        return true;
    }
}
