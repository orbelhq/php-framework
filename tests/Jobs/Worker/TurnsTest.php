<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Jobs\Execution\JobAction;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Worker\Turns;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use PHPUnit\Framework\TestCase;

final class TurnsTest extends TestCase
{
    public function testGivesEachListenerItsTurn(): void
    {
        [$weigh, $wrap] = self::actions();
        $turns = new Turns();
        $served = [];

        for ($turn = 0; $turn < 4; ++$turn) {
            $next = array_first($turns->order([$weigh, $wrap]));
            self::assertNotNull($next);
            $turns->serve($next);
            $served[] = $next->declared->name;
        }

        self::assertSame(['WeighBread', 'WrapBread', 'WeighBread', 'WrapBread'], $served);
    }

    public function testServesTheSameOneAgainWhenNobodyElseWaits(): void
    {
        [$weigh] = self::actions();
        $turns = new Turns();
        $turns->serve($weigh);

        self::assertSame([$weigh], $turns->order([$weigh]));
    }

    public function testKeepsTheOnesThatHadTheirTurnBehindTheOthers(): void
    {
        [$weigh, $wrap] = self::actions();
        $turns = new Turns();
        $turns->serve($weigh);

        self::assertSame([$wrap, $weigh], $turns->order([$weigh, $wrap]));
    }

    /** @return array{JobAction, JobAction} */
    private static function actions(): array
    {
        return [self::listening(WeighBread::class), self::listening(WrapBread::class)];
    }

    /** @param class-string $action */
    private static function listening(string $action): JobAction
    {
        $listener = array_first(Declared::by(static fn(): Listen => Listen::to('BreadBaked', $action)));
        self::assertNotNull($listener);

        return JobAction::of($listener, static fn(string $class): object => new $class());
    }
}
