<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain;

use Orbel\Kernel\Number\Number;
use Orbel\Kernel\Tests\Domain\Parcels\CountryCode;
use Orbel\Kernel\Tests\Domain\Parcels\CountryCodeInvalid;
use Orbel\Kernel\Tests\Domain\Parcels\Destination;
use Orbel\Kernel\Tests\Domain\Parcels\ShippingWeight;
use Orbel\Kernel\Tests\Domain\Parcels\WeightNegative;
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
        self::assertSame('1.25', new ShippingWeight(new Number('1.25'))->kilograms->value);
        $this->expectExceptionObject(new WeightNegative());

        new ShippingWeight(new Number('1')->minus(new Number('1.001')));
    }
}
