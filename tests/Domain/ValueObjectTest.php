<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain;

use Orbel\Decimal\Decimal;
use Orbel\Tests\Domain\Parcels\CountryCode;
use Orbel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Tests\Domain\Parcels\Destination;
use Orbel\Tests\Domain\Parcels\ShippingWeight;
use Orbel\Tests\Domain\Parcels\WeightNegative;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    public function testKeepsTheFieldsThatTheProjectGivesIt(): void
    {
        $destination = new Destination(new CountryCode('CI'), 'Abidjan');

        self::assertSame('CI', $destination->country->value);
        self::assertSame('Abidjan', $destination->city);
    }

    public function testRefusesWhatTheProjectRefuses(): void
    {
        $this->expectExceptionObject(new CountryCodeInvalid());

        new CountryCode('Ivory Coast');
    }

    public function testHoldsANumberWithTheRuleOfTheProject(): void
    {
        self::assertSame('1.25', new ShippingWeight(new Decimal('1.25'))->kilograms->value);
        $this->expectExceptionObject(new WeightNegative());

        new ShippingWeight(new Decimal('1')->minus(new Decimal('1.001')));
    }
}
