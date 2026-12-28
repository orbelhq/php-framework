<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Tests\Primitives\Parcels\ExchangeRate;
use Orbel\Kernel\Tests\Primitives\Parcels\ShippingWeight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RoundingMode;

final class DecimalRuleTest extends TestCase
{
    public function testAcceptsWhatTheProjectAccepts(): void
    {
        self::assertSame('0.000', new ShippingWeight('1')->minus(new ShippingWeight('1'))->value);
    }

    /** @param callable(): ShippingWeight $calculation */
    #[DataProvider('refused')]
    public function testRefusesWhatTheProjectRefuses(callable $calculation): void
    {
        $this->expectExceptionObject(new Invalid('weight_negative', 'A weight is 0 or more.'));

        $calculation();
    }

    /** @return iterable<string, array{callable(): ShippingWeight}> */
    public static function refused(): iterable
    {
        yield 'received' => [static fn(): ShippingWeight => new ShippingWeight('-0.001')];
        yield 'difference' => [static fn(): ShippingWeight => new ShippingWeight('1')->minus(new ShippingWeight('1.001'))];
        yield 'product' => [static fn(): ShippingWeight => new ShippingWeight('1')->times(new ExchangeRate('-1'), RoundingMode::HalfEven)];
    }
}
