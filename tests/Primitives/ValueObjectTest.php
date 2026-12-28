<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Number;
use Orbel\Kernel\Tests\Primitives\Parcels\CountryCode;
use Orbel\Kernel\Tests\Primitives\Parcels\Destination;
use Orbel\Kernel\Tests\Primitives\Parcels\ShippingWeight;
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
        $this->expectExceptionObject(new Invalid('country_code_invalid', 'A country code has two capital letters.'));

        new CountryCode('Ivory Coast');
    }

    public function testHoldsANumberWithTheRuleOfTheProject(): void
    {
        self::assertSame('1.25', new ShippingWeight(new Number('1.25'))->kilograms->value);
        $this->expectExceptionObject(new Invalid('weight_negative', 'A weight is 0 or more.'));

        new ShippingWeight(new Number('1')->minus(new Number('1.001')));
    }
}
