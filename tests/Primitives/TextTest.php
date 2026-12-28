<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\CountryCode;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    public function testKeepsAGoodText(): void
    {
        self::assertSame('CI', new CountryCode('CI')->value);
    }

    public function testRefusesATextThatHasNotItsForm(): void
    {
        $this->expectExceptionObject(new Invalid('country_code_invalid', 'A country code has two capital letters.'));

        new CountryCode('Ivory Coast');
    }
}
