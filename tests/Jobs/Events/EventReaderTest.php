<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Events;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\ActionMethod;
use Orbel\Application\Caller;
use Orbel\Application\Json;
use Orbel\Decimal\Decimal;
use Orbel\Jobs\Events\EventReader;
use Orbel\Jobs\Events\UnreadableEvent;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\WeighBread;
use Orbel\Tests\Jobs\Bakery\WeighBreadInput;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EventReaderTest extends TestCase
{
    public function testGivesAFieldInTheTypeOfTheAction(): void
    {
        self::assertEquals([new BreadId('b1')], self::read(WrapBread::class, '{"breadId":"b1"}'));
    }

    public function testGivesTheFieldsOfAnInput(): void
    {
        $input = array_first(self::read(WeighBread::class, '{"breadId":"b1","flour":"rye","weight":500}'));

        self::assertInstanceOf(WeighBreadInput::class, $input);
        self::assertSame(['b1', 'rye', 500], [$input->breadId->value, $input->flour, $input->weight]);
    }

    public function testReadsWhatTheOutboxWrites(): void
    {
        $bakedAt = new DateTimeImmutable('2026-12-30T10:00:00.250Z');
        $price = new Decimal('2.50');
        $action = new class {
            public function run(Caller $caller, DateTimeImmutable $bakedAt, Decimal $price): void {}
        };

        $read = self::read($action::class, Json::write((object) ['bakedAt' => $bakedAt, 'price' => $price]));

        self::assertEquals([$bakedAt, $price], $read);
    }

    public function testIgnoresTheFieldsThatTheActionDoesNotRead(): void
    {
        self::assertCount(1, self::read(WrapBread::class, '{"breadId":"b1","colour":"brown"}'));
        self::assertCount(1, self::read(WeighBread::class, '{"breadId":"b1","flour":"rye","colour":"brown"}'));
    }

    #[TestWith(['{"breadId":"b1","flour":"rye"}'], 'an event before this field')]
    #[TestWith(['{"breadId":"b1","flour":"rye","weight":null}'], 'a field that holds nothing')]
    public function testGivesItsDefaultToAFieldThatIsMissing(string $payload): void
    {
        $input = array_first(self::read(WeighBread::class, $payload));

        self::assertInstanceOf(WeighBreadInput::class, $input);
        self::assertSame(800, $input->weight);
    }

    public function testGivesItsDefaultToAValueThatIsMissing(): void
    {
        $action = new class {
            public function run(Caller $caller, string $flour = 'rye'): void {}
        };

        self::assertSame(['rye'], self::read($action::class, '{}'));
    }

    #[TestWith(['{}', 'breadId required'], 'a missing field')]
    #[TestWith(['{"breadId":null}', 'breadId required'], 'a field that holds nothing')]
    #[TestWith(['{"breadId":7}', 'breadId wrong_type'], 'another type')]
    public function testSaysWhichFieldItCannotRead(string $payload, string $reason): void
    {
        $this->expectException(UnreadableEvent::class);
        $this->expectExceptionMessage("The action cannot read this event: {$reason}.");

        self::read(WrapBread::class, $payload);
    }

    #[TestWith(['{"breadId"', 'The event is not JSON.'])]
    #[TestWith(['[]', 'The event has no fields.'])]
    public function testRefusesWhatIsNotAnEvent(string $payload, string $sentence): void
    {
        $this->expectException(UnreadableEvent::class);
        $this->expectExceptionMessage($sentence);

        self::read(WrapBread::class, $payload);
    }

    public function testRefusesAtTheStartATypeThatNoEventHolds(): void
    {
        $action = new class {
            public function run(Caller $caller, PDO $breadId): void {}
        };

        $this->expectException(LogicException::class);

        EventReader::of(ActionMethod::of($action::class, 'run'));
    }

    /**
     * @param class-string $action
     * @return list<mixed>
     */
    private static function read(string $action, string $payload): array
    {
        return EventReader::of(ActionMethod::of($action, 'run'))->read($payload);
    }
}
