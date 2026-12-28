<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Conflict;
use Orbel\Kernel\Tests\Primitives\Parcels\Parcel;
use Orbel\Kernel\Tests\Primitives\Parcels\ParcelId;
use Orbel\Kernel\Tests\Primitives\Parcels\ParcelShipped;
use PHPUnit\Framework\TestCase;

final class AggregateRootTest extends TestCase
{
    public function testHasNoEventBeforeAnythingHappens(): void
    {
        self::assertSame([], new Parcel(ParcelId::new())->recordedEvents());
    }

    public function testRecordsWhatHappened(): void
    {
        $id = ParcelId::new();
        $parcel = new Parcel($id);

        $parcel->ship();

        $events = array_map(
            static fn(object $event): ?ParcelId => $event instanceof ParcelShipped ? $event->parcelId : null,
            $parcel->recordedEvents(),
        );

        self::assertSame([$id], $events);
    }

    public function testRecordsNothingWhenNothingChanged(): void
    {
        $parcel = new Parcel(ParcelId::new());

        $parcel->ship();
        $parcel->ship();

        self::assertCount(1, $parcel->recordedEvents());
    }

    public function testRecordsNothingWhenItRefuses(): void
    {
        $parcel = new Parcel(ParcelId::new());
        $parcel->lose();

        try {
            $parcel->ship();
            self::fail('A lost parcel was shipped.');
        } catch (Conflict $refusal) {
            self::assertSame('parcel_lost', $refusal->reason);
        }

        self::assertSame([], $parcel->recordedEvents());
    }
}
