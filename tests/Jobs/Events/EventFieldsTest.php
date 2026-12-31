<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Events;

use LogicException;
use Orbel\Jobs\Events\EventFields;
use Orbel\Tests\Persistence\Warehouse\Alarm;
use PHPUnit\Framework\TestCase;

final class EventFieldsTest extends TestCase
{
    public function testGivesWhatTheEventSends(): void
    {
        $event = new class {
            public static int $count = 0;

            public string $text = 'first';

            private string $hidden = 'second';

            public function shown(): string
            {
                return $this->hidden;
            }
        };

        self::assertSame(['text'], EventFields::of($event::class));
    }

    public function testRefusesAnAggregate(): void
    {
        $event = new class (new Alarm('a1')) {
            public function __construct(public readonly Alarm $alarm) {}
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('::$alarm is an aggregate, that changes after the event.');

        EventFields::of($event::class);
    }
}
