<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Worker\ChildProcess;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PlaceShareTest extends TestCase
{
    public function testGivesAListenerItsShareAndNoMore(): void
    {
        $sell = self::listener(SellBread::class);
        $places = self::share();
        $count = 0;
        $nested = static function () use (&$nested, &$count, $places, $sell): ?bool {
            ++$count;

            return $places->during($sell, $nested);
        };

        self::assertNull($places->during($sell, $nested));
        self::assertSame(2, $count);
    }

    public function testGivesAPlaceBackAfterTheWork(): void
    {
        $sell = self::listener(SellBread::class);
        $places = self::share();

        $worked = array_map(static fn(): ?bool => $places->during($sell, self::worked()), range(1, 5));

        self::assertSame([true, true, true, true, true], $worked);
    }

    public function testGivesAPlaceBackWhenAProgramOfTheWorkGoesOn(): void
    {
        $sell = self::listener(SellBread::class);
        $places = self::share();
        $left = [];
        $leaves = static function () use (&$left): bool {
            $left[] = Children::start(static fn() => sleep(20));

            return true;
        };

        $worked = array_map(static fn(): ?bool => $places->during($sell, $leaves), range(1, 3));

        array_map(static fn(ChildProcess $program) => $program->signal(SIGKILL), $left);
        array_map(Children::waitForEnd(...), $left);
        self::assertSame([true, true, true], $worked);
    }

    public function testLeavesTheOtherPlacesToTheOtherListeners(): void
    {
        $sell = self::listener(SellBread::class);
        $wrap = self::listener(WrapBread::class);
        $places = self::share();
        $wrapInside = static fn(): ?bool => $places->during($wrap, self::worked());

        self::assertTrue($places->during($sell, static fn(): ?bool => $places->during($sell, $wrapInside)));
    }

    public function testTakesBackThePlaceOfAProcessThatDiedWithItsPrograms(): void
    {
        $sell = self::listener(SellBread::class);
        $places = self::share();
        $dies = static fn(): ?bool => $places->during($sell, static function (): bool {
            proc_open(['sleep', '20'], [], $pipes);

            return posix_kill(posix_getpid(), SIGKILL);
        });

        array_map(static fn() => Children::waitForEnd(Children::start($dies)), range(1, 2));
        // The system ends the programs an instant after the order.
        Children::waitUntil(static fn(): bool => $places->during($sell, self::worked()) === true);

        self::assertTrue($places->during($sell, self::worked()));
    }

    private static function share(): PlaceShare
    {
        return new PlaceShare(Workshop::folder(), 2);
    }

    /** @return Closure(): bool */
    private static function worked(): Closure
    {
        return static fn(): bool => true;
    }

    /** @param class-string $action */
    private static function listener(string $action): Listen
    {
        return Declared::by(static fn(): Listen => Listen::to('BreadSold', $action))[0]
            ?? throw new RuntimeException('Nobody listens.');
    }
}
