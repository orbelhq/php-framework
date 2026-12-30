<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\Listen;
use Orbel\Jobs\ListeningAction;
use Orbel\Jobs\Turns;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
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
            $served[] = $next->listener->name;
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

    /** @return array{ListeningAction, ListeningAction} */
    private static function actions(): array
    {
        return [self::listening(WeighBread::class), self::listening(WrapBread::class)];
    }

    /** @param class-string $action */
    private static function listening(string $action): ListeningAction
    {
        $listener = array_first(Declared::by(static fn(): Listen => Listen::to('BreadBaked', $action)));
        self::assertNotNull($listener);

        return ListeningAction::of($listener, static fn(string $class): object => new $class());
    }
}
