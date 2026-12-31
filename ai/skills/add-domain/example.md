# Example

The orders of a shop. The gestures `cancel` and `ship`, the products, the routes and the tests are in the skill `add-action`.
The other refusals are written like the two that are shown.

- `src/Orders/Domain/Order.php`
- `src/Orders/Domain/OrderId.php`
- `src/Orders/Domain/CustomerId.php`
- `src/Orders/Domain/OrderStatus.php`
- `src/Orders/Domain/WantedLine.php`
- `src/Orders/Domain/OrderLine.php`
- `src/Orders/Domain/Money.php`
- `src/Orders/Domain/Errors/OrderEmpty.php`
- `src/Orders/Domain/Errors/OrderAlreadyShipped.php`
- `src/Orders/Domain/Events/OrderPlaced.php`
- `src/Orders/Domain/OrderRepository.php`
- `src/Orders/Application/PlaceOrder.php`
- `src/Orders/Application/PlaceOrderInput.php`
- `src/Orders/Application/OrderView.php`
- `src/Orders/Infrastructure/SqlOrderRepository.php`
- `src/Orders/Infrastructure/SqlOrderQueries.php`
- `migrations/20261227_150000_create_orders.sql`

## `src/Orders/Domain/Order.php`

```php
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
```

## `src/Orders/Domain/OrderId.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\Identifier;

final readonly class OrderId extends Identifier {}
```

## `src/Orders/Domain/CustomerId.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\Identifier;

final readonly class CustomerId extends Identifier {}
```

## `src/Orders/Domain/OrderStatus.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
}
```

## `src/Orders/Domain/WantedLine.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\ValueObject;

final readonly class WantedLine extends ValueObject
{
    public function __construct(public ProductId $productId, public int $quantity) {}
}
```

## `src/Orders/Domain/OrderLine.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use App\Orders\Domain\Errors\OrderInvalidQuantity;
use Orbel\Domain\ValueObject;

final readonly class OrderLine extends ValueObject
{
    public function __construct(
        public ProductId $productId,
        public string $product,
        public int $quantity,
        public Money $unitPrice,
    ) {
        OrderInvalidQuantity::when($quantity < 1 || $quantity > 100_000);
    }

    public function total(): Money
    {
        return $this->unitPrice->times($this->quantity);
    }
}
```

## `src/Orders/Domain/Money.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use App\Orders\Domain\Errors\InvalidCurrency;
use App\Orders\Domain\Errors\OrderInvalidAmount;
use App\Orders\Domain\Errors\OrderMixedCurrencies;
use Orbel\Domain\ValueObject;

/** The amount is in the smallest unit of its currency, such as cents. */
final readonly class Money extends ValueObject
{
    public function __construct(public int $amount, public string $currency)
    {
        InvalidCurrency::when(preg_match('/\A[A-Z]{3}\z/', $currency) !== 1);
        OrderInvalidAmount::when($amount < 0 || $amount > 10_000_000_000);
    }

    public function plus(self $other): self
    {
        OrderMixedCurrencies::when($other->currency !== $this->currency);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function times(int $quantity): self
    {
        return new self($this->amount * $quantity, $this->currency);
    }
}
```

## `src/Orders/Domain/Errors/OrderEmpty.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class OrderEmpty extends Invalid
{
    #[Override]
    protected $message = 'An order has at least one line.';
}
```

## `src/Orders/Domain/Errors/OrderAlreadyShipped.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class OrderAlreadyShipped extends Conflict
{
    #[Override]
    protected $message = 'The order is already shipped.';
}
```

## `src/Orders/Domain/Events/OrderPlaced.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain\Events;

use App\Orders\Domain\OrderId;

final readonly class OrderPlaced
{
    public function __construct(public OrderId $orderId) {}
}
```

## `src/Orders/Domain/OrderRepository.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

interface OrderRepository
{
    public function get(OrderId $id, CustomerId $customerId): Order;

    public function getAny(OrderId $id): Order;

    public function save(Order $order): void;
}
```

## `src/Orders/Application/PlaceOrder.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Order;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class PlaceOrder
{
    public function __construct(private OrderRepository $orders, private ProductGateway $products) {}

    public function run(Caller $caller, PlaceOrderInput $input): OrderView
    {
        $products = $this->products->listProducts(array_column($input->lines, 'productId'));
        $order = Order::place(OrderId::new(), new CustomerId($caller->id), $input->lines, $products, $caller->now);
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
```

## `src/Orders/Application/PlaceOrderInput.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\WantedLine;
use Orbel\Domain\ListOf;
use Orbel\Validation\Length;

final class PlaceOrderInput
{
    /** @var list<WantedLine> */
    #[ListOf(WantedLine::class)]
    #[Length(1, 100)]
    public array $lines;
}
```

## `src/Orders/Application/OrderView.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Money;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderLine;
use App\Orders\Domain\OrderStatus;
use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class OrderView extends View
{
    /** @param list<OrderLine> $lines */
    public function __construct(
        public OrderId $id,
        public CustomerId $customerId,
        public OrderStatus $status,
        #[ListOf(OrderLine::class)]
        public array $lines,
        public Money $total,
        public DateTimeImmutable $placedAt,
    ) {}
}
```

## `src/Orders/Infrastructure/SqlOrderRepository.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Order;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlOrderRepository implements OrderRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(OrderId $id, CustomerId $customerId): Order
    {
        return $this->database->get(Order::class, 'FROM orders WHERE id = ? AND customer_id = ?', $id, $customerId);
    }

    #[Override]
    public function getAny(OrderId $id): Order
    {
        return $this->database->get(Order::class, 'FROM orders WHERE id = ?', $id);
    }

    #[Override]
    public function save(Order $order): void
    {
        $this->database->save('orders', $order);
    }
}
```

## `src/Orders/Infrastructure/SqlOrderQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\ListOrdersInput;
use App\Orders\Application\OrderQueries;
use App\Orders\Application\OrderView;
use App\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlOrderQueries implements OrderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getOrder(Caller $caller, OrderId $orderId): OrderView
    {
        $sql = 'FROM orders WHERE id = ? AND customer_id = ?';

        return $this->reads->get(OrderView::class, $sql, $orderId, $caller->id);
    }

    #[Override]
    public function listOrders(Caller $caller, ListOrdersInput $input): Page
    {
        $sql = match ($input->sort) {
            'placedAt' => 'FROM orders WHERE customer_id = ? [AND status = ?] ORDER BY placed_at',
            default => 'FROM orders WHERE customer_id = ? [AND status = ?] ORDER BY placed_at DESC',
        };

        return $this->reads->page($input->page)->of(OrderView::class, $sql, $caller->id, $input->status);
    }
}
```

## `migrations/20261227_150000_create_orders.sql`

```sql
CREATE TABLE orders (
  id VARCHAR(255) PRIMARY KEY,
  customer_id VARCHAR(255) NOT NULL,
  status VARCHAR(20) NOT NULL,
  total_amount BIGINT NOT NULL,
  total_currency VARCHAR(3) NOT NULL,
  placed_at TIMESTAMPTZ(3) NOT NULL,
  version BIGINT NOT NULL
);
CREATE INDEX orders_customer ON orders (customer_id, placed_at, id);
CREATE TABLE order_lines (
  order_id VARCHAR(255) NOT NULL,
  position BIGINT NOT NULL,
  product_id VARCHAR(255) NOT NULL,
  product VARCHAR(200) NOT NULL,
  quantity BIGINT NOT NULL,
  unit_price_amount BIGINT NOT NULL,
  unit_price_currency VARCHAR(3) NOT NULL,
  PRIMARY KEY (order_id, position),
  FOREIGN KEY (order_id) REFERENCES orders (id)
);
```
