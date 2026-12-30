<?php

declare(strict_types=1);

namespace Orbel\Tests\Application;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\Json;
use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueFields;
use Orbel\Tests\Persistence\Warehouse\Box;
use Orbel\Tests\Persistence\Warehouse\BoxId;
use Orbel\Tests\Persistence\Warehouse\CrateState;
use Orbel\Tests\Persistence\Warehouse\Tariff;
use Orbel\Tests\Persistence\Warehouse\TariffId;
use Orbel\Tests\Persistence\Warehouse\Weight;
use Orbel\Tests\Routing\Library\BookId;
use Orbel\Tests\Routing\Library\BookInput;
use Orbel\Tests\Routing\Library\Price;
use Orbel\Tests\Routing\Library\SealedCode;
use Orbel\Tests\Routing\Library\Shelf;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JsonTest extends TestCase
{
    #[Before]
    public static function readTheValues(): void
    {
        ValueFields::readAtTheStart([Shelf::class, Price::class, SealedCode::class, Weight::class]);
    }

    public function testWritesAValueWithOneFieldWithoutAnObject(): void
    {
        self::assertSame('{"shelf":4,"other":null}', self::write(['shelf' => new Shelf(4), 'other' => null]));
    }

    public function testWritesANumberAsAText(): void
    {
        self::assertSame('{"weight":"1.25"}', self::write(['weight' => new Decimal('1.250')]));
    }

    public function testWritesTheFieldsThatTheProjectReceivesToBuildAValue(): void
    {
        self::assertSame('{"price":{"amount":12,"currency":"EUR"}}', self::write(['price' => new Price(12, 'EUR')]));
    }

    public function testRefusesAValueWhoseFieldCannotBeRead(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(SealedCode::class . ' hides a field of its constructor, or has none.');

        self::write(['code' => new SealedCode('known')]);
    }

    public function testWritesATimeInUtc(): void
    {
        $time = new DateTimeImmutable('2027-01-05T10:00:00.5+01:00');

        self::assertSame('{"at":"2027-01-05T09:00:00.500Z"}', self::write(['at' => $time]));
    }

    #[TestWith([new Tariff(new TariffId('t1'), [])], 'an aggregate')]
    #[TestWith([new Box(new BoxId('b1'), new Weight(new Decimal(3)))], 'an entity in a list')]
    public function testRefusesAnEntity(object $entity): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($entity::class . ' is neither a view nor a value.');

        self::write(['shown' => [$entity]]);
    }

    /** @param array<string, mixed> $fields */
    private static function write(array $fields): string
    {
        return Json::write((object) $fields);
    }

    /** @param string $type of a field */
    #[TestWith(['string'])]
    #[TestWith(['int'])]
    #[TestWith(['bool'])]
    #[TestWith([BookId::class])]
    #[TestWith([Decimal::class])]
    #[TestWith([CrateState::class])]
    #[TestWith([DateTimeImmutable::class])]
    public function testKnowsATypeOfOneValue(string $type): void
    {
        self::assertTrue(Json::isScalar($type));
    }

    #[TestWith(['array'], 'a list')]
    #[TestWith([Price::class], 'a value of the project')]
    #[TestWith([BookInput::class], 'an input')]
    public function testKnowsATypeOfSeveralValues(string $type): void
    {
        self::assertFalse(Json::isScalar($type));
    }
}
