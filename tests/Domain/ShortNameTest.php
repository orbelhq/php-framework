<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain;

use Orbel\Domain\ShortName;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShortNameTest extends TestCase
{
    #[TestWith(['Shop\Orders\Application\PlaceOrder'], 'in a namespace')]
    #[TestWith(['PlaceOrder'], 'without a namespace')]
    public function testLeavesTheNamespaceOut(string $class): void
    {
        self::assertSame('PlaceOrder', ShortName::of($class));
    }
}
