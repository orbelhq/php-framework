<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Closure;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\WaitingJobs;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadBaked;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class WaitingJobsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsTheListenersThatHaveAJob(string $server): void
    {
        $workshop = self::workshop($server, static function (): void {
            Listen::to('BreadBaked', WeighBread::class);
            Listen::to('BreadSold', SellBread::class);
            Listen::to('BreadSold', WrapBread::class);
        });

        self::assertSame([], $workshop->ready());

        $workshop->record('b1');

        self::assertSame(['SellBread', 'WrapBread'], $workshop->ready());
    }

    public function testAsksNothingWhenNobodyListens(): void
    {
        $base = TestDatabase::unreachable();

        self::assertSame([], new WaitingJobs($base->readSide, $base->connection->engine, [])->ready());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsTheOrderOfEachDomainApart(string $server): void
    {
        $slow = Declared::by(static fn(): Listen => Listen::to('BreadBaked', WeighBread::class), 'Shipping');
        $quick = Declared::by(static fn(): Listen => Listen::to('BreadSold', WrapBread::class), 'Statistics');
        $workshop = new Workshop(TestDatabase::withCrates($server), [...$slow, ...$quick], self::sellNothing(...));
        $workshop->record('b1', [self::baked('b1'), new BreadSold(new BreadId('b1'))]);

        self::assertSame(['WeighBread', 'WrapBread'], $workshop->ready());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testMakesAllTheListenersOfADomainWaitForTheSameEvent(string $server): void
    {
        $workshop = self::workshop($server, static function (): void {
            Listen::to('BreadBaked', WeighBread::class);
            Listen::to('BreadSold', WrapBread::class);
        });
        $workshop->record('b1', [self::baked('b1'), new BreadSold(new BreadId('b1'))]);

        self::assertSame(['WeighBread'], $workshop->ready());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testWaitsForTheTimeOfADelayedJob(string $server): void
    {
        $workshop = self::workshop(
            $server,
            static fn(): Listen => Listen::to('BreadSold', SellBread::class)->after('24 hours'),
        );
        $workshop->record('b1');

        self::assertSame([], $workshop->ready());

        $workshop->base->prepare("UPDATE background_jobs SET available_at = '2026-01-01 00:00:00'");

        self::assertSame(['SellBread'], $workshop->ready());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testAsksOneQuestionForManyJobs(string $server): void
    {
        self::assertSame([1, 1], [self::questionsFor(10, $server), self::questionsFor(1_000, $server)]);
    }

    private static function questionsFor(int $jobs, string $server): int
    {
        $workshop = self::workshop($server, static function (): void {
            Listen::to('BreadBaked', WeighBread::class);
            Listen::to('BreadSold', SellBread::class);
        });
        $sold = new BreadSold(new BreadId('b1'));
        $workshop->record('b1', [$sold, ...array_fill(0, $jobs - 1, $sold)]);
        $source = new CountedSource($workshop->base->readSide);

        new WaitingJobs($source, $workshop->base->connection->engine, $workshop->actions)->ready();

        return $source->statements;
    }

    private static function sellNothing(): void {}

    private static function baked(string $bread): BreadBaked
    {
        return new BreadBaked(new BreadId($bread), 'rye', 800);
    }

    /** @param Closure(): mixed $declare */
    private static function workshop(string $server, Closure $declare): Workshop
    {
        return new Workshop(TestDatabase::withCrates($server), Declared::by($declare), self::sellNothing(...));
    }
}
