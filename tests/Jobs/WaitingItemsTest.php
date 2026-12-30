<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Jobs\Schedule;
use Orbel\Jobs\ScheduledJobs;
use Orbel\Jobs\WaitingItems;
use Orbel\Tests\Jobs\Bakery\BreadQueries;
use Orbel\Tests\Jobs\Bakery\ThrowBread;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WaitingItemsTest extends TestCase
{
    #[TestWith([10])]
    #[TestWith([1_000])]
    public function testReadsTheItemsWithOneQuestion(int $count): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        $schedule = Declared::schedule(static fn(): Schedule => Schedule::daily('03:00', ThrowBread::class)
            ->each(BreadQueries::class, 'listStaleBread'));
        $payloads = array_map(static fn(int $item): array => ['breadId' => "b{$item}"], range(1, $count));
        $jobs = new ScheduledJobs($base->transaction);
        $base->transaction->run(static fn() => $jobs->add($schedule, Schedule::ITEM, $payloads));
        $source = new CountedSource($base->readSide);

        $items = new WaitingItems($source)->of('ThrowBread', 'breadId');

        self::assertCount($count, $items);
        self::assertSame(1, $source->statements);
    }
}
