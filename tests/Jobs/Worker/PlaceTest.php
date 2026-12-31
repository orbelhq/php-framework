<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Closure;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\Place;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Workshop;
use PHPUnit\Framework\TestCase;

final class PlaceTest extends TestCase
{
    public function testIsReadyAfterItsFirstPromise(): void
    {
        $place = self::open(static function (Heartbeat $heartbeat): void {
            usleep(200_000);
            $heartbeat->promise(60_000);
            sleep(20);
        });
        $place->look();
        self::assertFalse($place->isReady);

        self::waitUntilReady($place);

        self::assertFalse($place->isLate());
        self::assertFalse($place->isEmpty());
        self::end($place);
    }

    public function testIsLateAfterItsPromise(): void
    {
        $place = self::open(static function (Heartbeat $heartbeat): void {
            $heartbeat->promise(1);
            sleep(20);
        });

        self::waitUntilReady($place);
        usleep(2_000);

        self::assertTrue($place->isLate());
        self::end($place);
        self::assertTrue($place->isEmpty());
    }

    public function testReceivesTheOrderToStopOnlyOnceItIsReady(): void
    {
        $file = Workshop::folder() . '/orders';
        file_put_contents($file, '');
        $place = self::open(static function (Heartbeat $heartbeat) use ($file): void {
            usleep(200_000);
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, static fn() => file_put_contents($file, 'stop ', FILE_APPEND));
            $heartbeat->promise(60_000);

            while (file_get_contents($file) === '') {
                usleep(5_000);
            }

            usleep(100_000);
        });

        Children::waitUntil(static function () use ($place): bool {
            $place->stop();
            $place->look();

            return $place->isEmpty();
        });

        self::assertSame('stop ', file_get_contents($file));
    }

    /** @param Closure(Heartbeat): void $work */
    private static function open(Closure $work): Place
    {
        return Place::open(
            Workshop::folder() . '/place-of-a-test',
            static fn(Heartbeat $heartbeat) => Children::workThenDie(static fn() => $work($heartbeat)),
        );
    }

    private static function waitUntilReady(Place $place): void
    {
        Children::waitUntil(static function () use ($place): bool {
            $place->look();

            return $place->isReady;
        });
    }

    private static function end(Place $place): void
    {
        $place->kill();
        Children::waitUntil(static function () use ($place): bool {
            $place->look();

            return $place->isEmpty();
        });
    }
}
