<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Events;

use Orbel\Jobs\Events\EventMetrics;
use Orbel\Jobs\Events\Listeners;
use Orbel\Jobs\Events\SqlOutbox;
use Orbel\Jobs\Listen;
use Orbel\Observability\Metrics\Metrics;
use Orbel\Observability\Metrics\MetricsPage;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EventMetricsTest extends TestCase
{
    public function testShowsZeroBeforeTheFirstTime(): void
    {
        $metrics = Metrics::empty();

        new EventMetrics($metrics)->announce(['BreadSold']);

        self::assertStringContainsString("events_total{event=\"BreadSold\"} 0\n", self::text($metrics));
    }

    public function testCountsTheEventsThatAreStored(): void
    {
        [$metrics, $transaction] = [Metrics::empty(), TestDatabase::empty('sqlite:')->transaction];
        $events = [new BreadSold(new BreadId('b1')), new BreadSold(new BreadId('b2'))];

        $transaction->run(static fn() => new EventMetrics($metrics)->countOnceStored($events, $transaction));

        self::assertStringContainsString("events_total{event=\"BreadSold\"} 2\n", self::text($metrics));
    }

    public function testCountsWhatTheOutboxKeeps(): void
    {
        [$metrics, $base] = [Metrics::empty(), TestDatabase::withCrates('sqlite:')];
        $declared = Declared::by(static fn() => Listen::to('BreadSold', WrapBread::class));
        $listeners = Listeners::of($declared, [BreadSold::class]);
        $outbox = new SqlOutbox($base->transaction, $listeners, new EventMetrics($metrics));

        $base->transaction->run(static fn() => $outbox->add('breads b1', [new BreadSold(new BreadId('b1'))]));

        self::assertStringContainsString("events_total{event=\"BreadSold\"} 1\n", self::text($metrics));
    }

    public function testDoesNotCountTheEventOfARefusedAction(): void
    {
        [$metrics, $transaction] = [Metrics::empty(), TestDatabase::empty('sqlite:')->transaction];

        try {
            $transaction->run(static function () use ($metrics, $transaction): never {
                new EventMetrics($metrics)->countOnceStored([new BreadSold(new BreadId('b1'))], $transaction);

                throw new RuntimeException('Refused.');
            });
        } catch (RuntimeException) {
            self::assertStringNotContainsString('events_total', self::text($metrics));
        }
    }

    private static function text(Metrics $metrics): string
    {
        return new MetricsPage($metrics, [])->text();
    }
}
