<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Aggregate;

use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Persistence\Warehouse\Alarm;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class RecordedEventsTest extends TestCase
{
    public function testSendsTheEventsOfAnAggregateOnce(): void
    {
        $base = self::withAlarms();
        $alarm = new Alarm('a1');
        $alarm->ring();
        $alarm->ring();

        $base->transaction->run(static function () use ($base, $alarm): void {
            $base->database->save('alarms', $alarm);
            $base->database->save('alarms', $alarm);
        });

        self::assertEquals([['alarms a1', [new stdClass(), new stdClass()]]], $base->sent->all);
    }

    public function testSendsAnEventEvenWhenNoFieldChanged(): void
    {
        $base = self::withAlarms();
        $alarm = new Alarm('a1');
        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
        $alarm->ring();

        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));

        self::assertEquals([['alarms a1', [new stdClass()]]], $base->sent->all);
    }

    public function testSendsTheEventsOfAnAggregateThatItRemoves(): void
    {
        $base = self::withAlarms();
        $alarm = new Alarm('a1');
        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
        $alarm->ring();

        $base->transaction->run(static fn() => $base->database->remove('alarms', $alarm));

        self::assertEquals([['alarms a1', [new stdClass()]]], $base->sent->all);
    }

    public function testKeepsTheEventsOfAnActionThatFailed(): void
    {
        $base = self::withAlarms();
        $alarm = new Alarm('a1');
        $alarm->ring();

        try {
            $base->transaction->run(static function () use ($base, $alarm): never {
                $base->database->save('alarms', $alarm);

                throw new RuntimeException('The siren is broken.');
            });
        } catch (RuntimeException) {
            self::assertEquals([new stdClass()], $alarm->recordedEvents());
        }
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testRefusesAnEventOfAnAggregateThatAnotherOneMoved(string $server): void
    {
        $base = self::withAlarms($server);
        $alarm = new Alarm('a1');
        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
        $other = $base->again();
        $other->transaction->run(static function () use ($other): void {
            $same = $other->database->get(Alarm::class, 'FROM alarms WHERE id = ?', 'a1');
            $same->ring();
            $other->database->save('alarms', $same);
        });
        $alarm->ring();

        $this->expectException(StaleObject::class);

        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testHoldsTheAggregateWhoseEventItSends(string $server): void
    {
        $base = self::withAlarms($server);
        $alarm = new Alarm('a1');
        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));
        $alarm->ring();

        $base->transaction->run(static fn() => $base->database->save('alarms', $alarm));

        self::assertSame(2, $alarm->version());
    }

    private static function withAlarms(string $server = 'sqlite:'): TestDatabase
    {
        $table = 'CREATE TABLE alarms (id VARCHAR(36) PRIMARY KEY, version BIGINT NOT NULL)';

        return TestDatabase::withCrates($server)->prepare($table);
    }
}
