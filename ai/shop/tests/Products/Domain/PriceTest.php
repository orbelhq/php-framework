<?php

declare(strict_types=1);

namespace App\Tests\Products\Domain;

use App\Products\Domain\Errors\ProductInvalidPrice;
use App\Products\Domain\Price;
use PHPUnit\Framework\TestCase;

final class PriceTest extends TestCase
{
    public function testProductInvalidPriceAccepts(): void
    {
        self::assertSame(10_000_000_000, new Price(10_000_000_000, 'EUR')->amount);
    }

    public function testProductInvalidPriceRejectsMoreThan10Billion(): void
    {
        $this->expectException(ProductInvalidPrice::class);
        new Price(10_000_000_001, 'EUR');
    }

    public function testProductInvalidPriceRejectsLessThanNothing(): void
    {
        $this->expectException(ProductInvalidPrice::class);
        new Price(-1, 'EUR');
    }

    public function testProductInvalidPriceRejectsAnUnknownCurrency(): void
    {
        $this->expectException(ProductInvalidPrice::class);
        new Price(100, 'eur');
    }
}
