<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Schema;

use DateTimeImmutable;
use LogicException;
use Orbel\Domain\ValueFields;
use Orbel\Tests\Validation\Visits\BookRoomInput;
use Orbel\Tests\Validation\Visits\DoorCode;
use Orbel\Tests\Validation\Visits\GuestEmail;
use Orbel\Tests\Validation\Visits\Rooms;
use Orbel\Tests\Validation\Visits\SearchRoomsInput;
use Orbel\Tests\Validation\Visits\Seats;
use Orbel\Tests\Validation\Visits\Stay;
use Orbel\Tests\Validation\Visits\StayInput;
use Orbel\Tests\Validation\Visits\TextExampleInput;
use Orbel\Tests\Validation\Visits\TripInput;
use Orbel\Tests\Validation\Visits\VisitKind;
use Orbel\Tests\Validation\Visits\WrongExampleInput;
use Orbel\Validation\Faults;
use Orbel\Validation\Field;
use Orbel\Validation\FieldPath;
use Orbel\Validation\Reader\ObjectReader;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Schema\NamedSchemas;
use PHPUnit\Framework\TestCase;

final class FieldNotesTest extends TestCase
{
    public function testShowsAnExample(): void
    {
        $room = new TypeReader()->object(BookRoomInput::class);
        $code = $room->fields['code'] ?? self::fail('No code.');
        $schema = $code->schema(new NamedSchemas(static fn(string $class): string => $class, '#/$defs/'));

        self::assertSame(
            '{"type":"string","minLength":5,"maxLength":5,"examples":["REF-1"]}',
            json_encode($schema),
        );
    }

    public function testChecksTheExampleOfAnAddressWithItsType(): void
    {
        $rooms = new TypeReader(isText: true)->object(SearchRoomsInput::class);

        $found = $rooms->read((object) ['floor' => '3'], new FieldPath(new Faults()));

        self::assertSame(['floor' => 'default 1, examples [5]'], self::notes($rooms));
        self::assertSame(3, $found instanceof SearchRoomsInput ? $found->floor : null);
    }

    public function testShowsOnlyTheDefaultsThatNeverChange(): void
    {
        ValueFields::readAtTheStart([Seats::class]);

        self::assertSame(
            [
                'nights' => 'default 1',
                'luggage' => '',
                'leavesAt' => '',
                'price' => 'default "9.5"',
                'seats' => 'default 2',
                'kind' => 'default "sale"',
                'code' => 'examples ["TRIP-7"]',
            ],
            self::notes(new TypeReader()->object(TripInput::class)),
        );
    }

    /** @return array<string, string> by field */
    private static function notes(ObjectReader $input): array
    {
        $named = new NamedSchemas(static fn(string $class): string => $class, '#/$defs/');

        return array_map(static function (Field $field) use ($named): string {
            $schema = (array) $field->schema($named)->jsonSerialize();
            $notes = [];

            foreach (array_intersect_key($schema, ['default' => 0, 'examples' => 0]) as $word => $value) {
                $notes[] = "{$word} " . json_encode($value, JSON_THROW_ON_ERROR);
            }

            return implode(', ', $notes);
        }, $input->allFields());
    }

    public function testNeverShowsADefaultThatChangesOrHides(): void
    {
        ValueFields::readAtTheStart([Rooms::class, Stay::class, DoorCode::class, GuestEmail::class]);
        $input = new TypeReader()->object(StayInput::class);
        $stay = $input->read((object) ['needed' => 1], new FieldPath(new Faults()));

        self::assertSame(
            ['needed' => '', 'spare' => '', 'stay' => '', 'code' => '', 'email' => ''],
            self::notes($input),
        );
        self::assertInstanceOf(StayInput::class, $stay);
        self::assertSame([1, null, 1], [$stay->needed->value, $stay->spare, $stay->stay->nights]);
        self::assertGreaterThan(new DateTimeImmutable('-1 minute'), $stay->stay->startsAt);
        self::assertTrue($stay->code->opens('1234'));
        self::assertSame('ada@example.com', $stay->email->address);
    }

    public function testLeavesEachDefaultToTheClass(): void
    {
        $trip = new TypeReader()->object(TripInput::class)->read((object) [], new FieldPath(new Faults()));

        self::assertInstanceOf(TripInput::class, $trip);
        self::assertSame([1, 1, 2], [$trip->nights, $trip->luggage->bags, $trip->seats->value]);
        self::assertSame(['9.5', VisitKind::Sale, null], [$trip->price->value, $trip->kind, $trip->code]);
        self::assertGreaterThan(new DateTimeImmutable('-1 minute'), $trip->leavesAt);
    }

    public function testNeverReadsAnExampleAsAValue(): void
    {
        $faults = new Faults();
        $room = new TypeReader()->object(BookRoomInput::class);

        $given = $room->read((object) ['code' => 'REF-2'], new FieldPath($faults));
        $room->read((object) [], new FieldPath($faults));

        self::assertSame('REF-2', $given instanceof BookRoomInput ? $given->code : null);
        self::assertSame(['required'], array_column($faults->all, 'code'));
    }

    public function testRefusesATextForTheExampleOfANumber(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('refuses its own #[Example]: must be a whole number.');

        new TypeReader(isText: true)->object(TextExampleInput::class);
    }

    public function testRefusesAtTheStartAnExampleThatTheFieldRefuses(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            WrongExampleInput::class . '::$code refuses its own #[Example]: must have 5 to 5 characters. '
            . 'Write a value that it accepts (E6).',
        );

        new TypeReader()->object(WrongExampleInput::class);
    }
}
