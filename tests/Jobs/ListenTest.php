<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use LogicException;
use Orbel\Jobs\Listen;
use Orbel\Persistence\Isolation;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ListenTest extends TestCase
{
    public function testActsAtOnceAndInOrder(): void
    {
        [$listener] = Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class));

        self::assertSame(
            ['BreadBaked', WrapBread::class, 'WrapBread', 'Shipping', 0, true],
            [
                $listener->event,
                $listener->action,
                $listener->name,
                $listener->domain,
                $listener->delaySeconds,
                $listener->keepsOrder,
            ],
        );
    }

    public function testActsLaterWithoutAnyOrder(): void
    {
        [$listener] = Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->after('24 hours'),
        );

        self::assertSame([86_400, false], [$listener->delaySeconds, $listener->keepsOrder]);
    }

    public function testActsAtOnceWithoutAnyOrder(): void
    {
        [$listener] = Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->anyOrder());

        self::assertSame([0, false], [$listener->delaySeconds, $listener->keepsOrder]);
    }

    #[TestWith(['tomorrow'])]
    #[TestWith(['0 minutes'])]
    public function testRefusesADelayThatIsNotADuration(string $delay): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("WrapBread: write after() as '10 minutes', '24 hours' or '3 days' (F1).");

        Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->after($delay));
    }

    public function testRunsInAShortTransactionByDefault(): void
    {
        [$listener] = Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class));

        self::assertSame(
            [60, 10, null, null, true, Isolation::ReadCommitted],
            [
                $listener->timeoutSeconds,
                $listener->statementSeconds,
                $listener->callSeconds,
                $listener->mostAtOnce,
                $listener->isInTransaction,
                $listener->isolation,
            ],
        );
    }

    /** @param list<int> $seconds */
    #[TestWith(['5 seconds', [5, 5, 5]])]
    #[TestWith(['15 minutes', [900, 900, 900]])]
    public function testGivesItsTimeToItsStatementsAndItsCalls(string $duration, array $seconds): void
    {
        [$listener] = Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->timeout($duration),
        );

        self::assertSame($seconds, [$listener->timeoutSeconds, $listener->statementSeconds, $listener->callSeconds]);
    }

    #[TestWith(['16 minutes'])]
    #[TestWith(['soon'])]
    public function testRefusesAWrongTimeout(string $duration): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('write timeout() as \'2 minutes\', 15 minutes at most.');

        Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->timeout($duration));
    }

    public function testLimitsHowManyRunAtTheSameTime(): void
    {
        [$listener] = Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->concurrency(1),
        );

        self::assertSame(1, $listener->mostAtOnce);
    }

    public function testRefusesALimitOfNone(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('concurrency() accepts 1 or more (F18).');

        Declared::by(static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->concurrency(0));
    }

    public function testChoosesItsTransaction(): void
    {
        [$alone] = Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->outsideTransaction(),
        );
        [$strict] = Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->serializable(),
        );

        self::assertFalse($alone->isInTransaction);
        self::assertSame(Isolation::Serializable, $strict->isolation);
    }

    public function testRefusesAnIsolationWithoutATransaction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('->outsideTransaction() has none (T14)');

        Declared::by(
            static fn(): Listen => Listen::to('BreadBaked', WrapBread::class)->serializable()->outsideTransaction(),
        );
    }
}
