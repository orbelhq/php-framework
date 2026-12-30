<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Closure;
use Orbel\Cache\Entry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** One request asks the database, and the others wait for what it keeps. */
final class EntryTest extends TestCase
{
    public function testKeepsWhatItReadsThenEndsItsTurn(): void
    {
        $driver = new ScriptedDriver([], [true]);

        self::assertSame('fresh', self::shown($driver));
        self::assertSame(['fresh'], $driver->written);
        self::assertTrue($driver->isTurnEnded);
    }

    public function testWaitsForTheRequestThatReads(): void
    {
        $driver = new ScriptedDriver([null, null, 'from the other'], [false]);

        self::assertSame('from the other', self::shown($driver));
        self::assertSame([], $driver->written);
        self::assertFalse($driver->isTurnEnded);
    }

    public function testLooksOnceMoreWhenItsTurnComes(): void
    {
        $driver = new ScriptedDriver([null, 'from the one before'], [true]);

        self::assertSame('from the one before', self::shown($driver));
        self::assertTrue($driver->isTurnEnded);
    }

    public function testKeepsNothingWhenTheDriverFails(): void
    {
        $driver = new ScriptedDriver([], [null]);

        self::assertSame('fresh', self::shown($driver));
        self::assertSame([], $driver->written);
        self::assertFalse($driver->isTurnEnded);
    }

    public function testTakesTheTurnOfARequestThatStopped(): void
    {
        $driver = new ScriptedDriver([], [false, true]);

        self::assertSame('fresh', self::shown($driver));
        self::assertSame(['fresh'], $driver->written);
    }

    public function testReadsByItselfWhenTheOtherTakesTooLong(): void
    {
        $before = hrtime(true);

        self::assertSame('fresh', self::shown(new ScriptedDriver([], [])));
        self::assertEqualsWithDelta(10.0, (hrtime(true) - $before) / 1_000_000_000, 0.5);
    }

    public function testEndsItsTurnWhenTheQueryFails(): void
    {
        $driver = new ScriptedDriver([], [true]);

        try {
            self::shown($driver, static fn(): string => throw new RuntimeException('The database is closed.'));
        } catch (RuntimeException $error) {
            self::assertSame('The database is closed.', $error->getMessage());
        }

        self::assertTrue($driver->isTurnEnded);
        self::assertSame([], $driver->written);
    }

    /** @param ?Closure(): string $query */
    private static function shown(ScriptedDriver $driver, ?Closure $query = null): string
    {
        return new Entry($driver, 'title', 60)->shown(
            static fn(string $text): string => $text,
            $query ?? static fn(): string => 'fresh',
        );
    }
}
