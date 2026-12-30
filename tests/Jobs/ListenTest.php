<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use LogicException;
use Orbel\Jobs\Listen;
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
}
