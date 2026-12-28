<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\CountryCode;
use Orbel\Kernel\Tests\Primitives\Parcels\Destination;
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

    public function testIsTheSameWhenItsFieldsAreTheSame(): void
    {
        $destination = new Destination(new CountryCode('CI'), 'Abidjan');

        self::assertEquals(new Destination(new CountryCode('CI'), 'Abidjan'), $destination);
        self::assertNotEquals(new Destination(new CountryCode('CI'), 'Bouaké'), $destination);
    }
}
