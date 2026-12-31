<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use App\Orders\Domain\Errors\OrderAlreadyCancelled;
use App\Orders\Domain\Errors\OrderAlreadyShipped;
use App\Orders\Domain\Errors\OrderEmpty;
use App\Orders\Domain\Errors\OrderProductNotForSale;
use App\Orders\Domain\Errors\OrderUnknownProduct;
use App\Orders\Domain\Events\OrderPlaced;
use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;

final class Order extends AggregateRoot
{
    /** @param list<OrderLine> $lines */
    private function __construct(
        public readonly OrderId $id,
        public readonly CustomerId $customerId,
        public private(set) OrderStatus $status,
        #[ListOf(OrderLine::class)]
        public readonly array $lines,
        public readonly Money $total,
        public readonly DateTimeImmutable $placedAt,
    ) {}

    /**
     * @param list<WantedLine> $wanted
     * @param list<OrderedProduct> $products
     */
    public static function place(
        OrderId $id,
        CustomerId $customerId,
        array $wanted,
        array $products,
        DateTimeImmutable $now,
    ): self {
        OrderEmpty::when($wanted === []);
        $lines = array_map(static fn(WantedLine $one): OrderLine => self::line($one, $products), $wanted);
        $order = new self($id, $customerId, OrderStatus::Placed, $lines, self::sum($lines), $now);
        $order->record(new OrderPlaced($id));

        return $order;
    }

    public function cancel(): void
    {
        OrderAlreadyShipped::when($this->status === OrderStatus::Shipped);
        $this->status = OrderStatus::Cancelled;
    }

    public function ship(): void
    {
        OrderAlreadyCancelled::when($this->status === OrderStatus::Cancelled);
        $this->status = OrderStatus::Shipped;
    }

    /** @param list<OrderedProduct> $products */
    private static function line(WantedLine $wanted, array $products): OrderLine
    {
        $isWanted = static fn(OrderedProduct $one): bool => $one->id->value === $wanted->productId->value;
        $product = array_find($products, $isWanted);
        OrderUnknownProduct::when($product === null);
        OrderProductNotForSale::when(!$product->isForSale);

        return new OrderLine($product->id, $product->name, $wanted->quantity, $product->price);
    }

    /** @param non-empty-list<OrderLine> $lines */
    private static function sum(array $lines): Money
    {
        $total = new Money(0, $lines[0]->unitPrice->currency);

        foreach ($lines as $line) {
            $total = $total->plus($line->total());
        }

        return $total;
    }
}
