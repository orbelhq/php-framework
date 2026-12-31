<?php

declare(strict_types=1);

namespace App\Tests\Orders\Domain;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Errors\InvalidCurrency;
use App\Orders\Domain\Errors\OrderAlreadyCancelled;
use App\Orders\Domain\Errors\OrderAlreadyShipped;
use App\Orders\Domain\Errors\OrderEmpty;
use App\Orders\Domain\Errors\OrderInvalidAmount;
use App\Orders\Domain\Errors\OrderInvalidQuantity;
use App\Orders\Domain\Errors\OrderMixedCurrencies;
use App\Orders\Domain\Errors\OrderProductNotForSale;
use App\Orders\Domain\Errors\OrderUnknownProduct;
use App\Orders\Domain\Money;
use App\Orders\Domain\Order;
use App\Orders\Domain\OrderedProduct;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderStatus;
use App\Orders\Domain\ProductId;
use App\Orders\Domain\WantedLine;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    public function testOrderEmptyAccepts(): void
    {
        self::assertSame(OrderStatus::Placed, self::order('book')->status);
    }

    public function testOrderEmptyRejects(): void
    {
        $this->expectException(OrderEmpty::class);
        self::order();
    }

    public function testOrderAlreadyShippedAccepts(): void
    {
        $order = self::order('book');
        $order->cancel();
        self::assertSame(OrderStatus::Cancelled, $order->status);
    }

    public function testOrderAlreadyShippedRejects(): void
    {
        $order = self::order('book');
        $order->ship();
        $this->expectException(OrderAlreadyShipped::class);
        $order->cancel();
    }

    public function testOrderAlreadyCancelledAccepts(): void
    {
        $order = self::order('book');
        $order->ship();
        self::assertSame(OrderStatus::Shipped, $order->status);
    }

    public function testOrderAlreadyCancelledRejects(): void
    {
        $order = self::order('book');
        $order->cancel();
        $this->expectException(OrderAlreadyCancelled::class);
        $order->ship();
    }

    public function testOrderUnknownProductAccepts(): void
    {
        self::assertSame('Book', self::order('book')->lines[0]->product);
    }

    public function testOrderUnknownProductRejects(): void
    {
        $this->expectException(OrderUnknownProduct::class);
        self::order('unknown');
    }

    public function testOrderProductNotForSaleAccepts(): void
    {
        self::assertSame(12_00, self::order('book')->total->amount);
    }

    public function testOrderProductNotForSaleRejects(): void
    {
        $this->expectException(OrderProductNotForSale::class);
        self::order('old');
    }

    public function testOrderMixedCurrenciesAccepts(): void
    {
        self::assertEquals(new Money(24_00, 'EUR'), self::order('book', 'book')->total);
    }

    public function testOrderMixedCurrenciesRejects(): void
    {
        $this->expectException(OrderMixedCurrencies::class);
        self::order('book', 'pen');
    }

    public function testOrderInvalidQuantityAccepts(): void
    {
        self::assertSame(1, self::ordered(1)->lines[0]->quantity);
        self::assertSame(100_000, self::ordered(100_000)->lines[0]->quantity);
    }

    public function testOrderInvalidQuantityRejects(): void
    {
        $this->expectException(OrderInvalidQuantity::class);
        self::ordered(100_001);
    }

    public function testOrderInvalidQuantityRejectsNone(): void
    {
        $this->expectException(OrderInvalidQuantity::class);
        self::ordered(0);
    }

    public function testOrderInvalidAmountAccepts(): void
    {
        self::assertSame(10_000_000_000, new Money(10_000_000_000, 'EUR')->amount);
    }

    public function testOrderInvalidAmountRejects(): void
    {
        $this->expectException(OrderInvalidAmount::class);
        new Money(10_000_000_001, 'EUR');
    }

    public function testOrderInvalidAmountRejectsLessThanNothing(): void
    {
        $this->expectException(OrderInvalidAmount::class);
        new Money(-1, 'EUR');
    }

    public function testInvalidCurrencyAccepts(): void
    {
        self::assertSame('XOF', new Money(100, 'XOF')->currency);
    }

    public function testInvalidCurrencyRejects(): void
    {
        $this->expectException(InvalidCurrency::class);
        new Money(100, 'eur');
    }

    private static function order(string ...$products): Order
    {
        $wanted = static fn(string $id): WantedLine => new WantedLine(new ProductId($id), 1);

        return self::place(array_map($wanted, array_values($products)));
    }

    private static function ordered(int $quantity): Order
    {
        return self::place([new WantedLine(new ProductId('book'), $quantity)]);
    }

    /** @param list<WantedLine> $wanted */
    private static function place(array $wanted): Order
    {
        $now = new DateTimeImmutable('2026-01-01');

        return Order::place(new OrderId('1'), new CustomerId('ann'), $wanted, self::products(), $now);
    }

    /** @return list<OrderedProduct> */
    private static function products(): array
    {
        return [
            new OrderedProduct(new ProductId('book'), 'Book', new Money(12_00, 'EUR'), isForSale: true),
            new OrderedProduct(new ProductId('pen'), 'Pen', new Money(3_00, 'USD'), isForSale: true),
            new OrderedProduct(new ProductId('old'), 'Old book', new Money(1_00, 'EUR'), isForSale: false),
        ];
    }
}
