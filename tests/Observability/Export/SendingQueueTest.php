<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Export;

use Orbel\Observability\Export\SendingQueue;
use Orbel\Tests\Jobs\Children;
use Override;
use PHPUnit\Framework\TestCase;

final class SendingQueueTest extends TestCase
{
    #[Override]
    protected function setUp(): void
    {
        apcu_clear_cache();
    }

    public function testGivesTheOldestFirst(): void
    {
        $queue = new SendingQueue('letters');
        $queue->add('a');
        $queue->add('b');

        self::assertSame(['a', 'b', null], [$queue->take(), $queue->take(), $queue->take()]);
    }

    public function testKnowsWhetherSomethingWaits(): void
    {
        $queue = new SendingQueue('letters');
        $before = $queue->isEmpty();
        $queue->add('a');

        self::assertSame([true, false], [$before, $queue->isEmpty()]);
    }

    public function testNeverMixesTwoNames(): void
    {
        new SendingQueue('letters')->add('a');

        self::assertNull(new SendingQueue('numbers')->take());
    }

    public function testLosesWhatFindsNoRoom(): void
    {
        $queue = new SendingQueue('letters', mostBytes: 3);
        array_map($queue->add(...), ['aa', 'bb', 'c']);

        self::assertSame(['aa', 'c', null], [$queue->take(), $queue->take(), $queue->take()]);
    }

    public function testFindsItsRoomAgain(): void
    {
        $queue = new SendingQueue('letters', mostBytes: 2);
        $queue->add('aa');
        $queue->take();
        $queue->add('bb');

        self::assertSame('bb', $queue->take());
    }

    public function testFindsTheRoomOfADeadProcessAgain(): void
    {
        $queue = new SendingQueue('letters', mostBytes: 2);
        apcu_inc('orbel:to-send:letters:bytes', 2);
        $queue->take();
        $queue->add('aa');

        self::assertSame('aa', $queue->take());
    }

    public function testGoesOnWithoutWhatADeadProcessDidNotFinish(): void
    {
        $queue = new SendingQueue('letters');
        apcu_inc('orbel:to-send:letters:last');
        $queue->add('b');

        self::assertSame('b', $queue->take());
    }

    public function testWaitsOnceForAllThatDeadProcessesDidNotFinish(): void
    {
        $queue = new SendingQueue('letters');
        apcu_inc('orbel:to-send:letters:last', 20);
        $queue->add('b');
        $start = hrtime(true);

        self::assertSame('b', $queue->take());
        self::assertEqualsWithDelta(0.1, (hrtime(true) - $start) / 1e9, 0.09);
    }

    public function testGivesEachItemOnceToSeveralProcesses(): void
    {
        $queue = new SendingQueue('letters');
        array_map($queue->add(...), array_map(strval(...), range(1, 400)));

        $children = array_map(static fn(): mixed => Children::start(static function () use ($queue): void {
            for ($item = $queue->take(); $item !== null; $item = $queue->take()) {
                apcu_inc("taken:{$item}");
            }
        }), range(1, 4));
        array_map(Children::waitForEnd(...), $children);

        $times = array_map(static fn(int $item): mixed => apcu_fetch("taken:{$item}"), range(1, 400));
        self::assertSame(array_fill(0, 400, 1), $times);
    }

    public function testKeepsWhatSeveralProcessesGiveTogether(): void
    {
        $queue = new SendingQueue('letters');

        $children = array_map(static fn(): mixed => Children::start(static function () use ($queue): void {
            array_map($queue->add(...), array_fill(0, 100, 'a'));
        }), range(1, 4));
        array_map(Children::waitForEnd(...), $children);

        $taken = '';

        for ($item = $queue->take(); $item !== null; $item = $queue->take()) {
            $taken .= $item;
        }

        self::assertSame(400, strlen($taken));
    }
}
