# Example

"Cancel an order", "ship an order", "list my orders", and their tests.

- `src/Orders/Application/CancelOrder.php`
- `src/Orders/Application/ShipOrder.php`
- `src/Orders/Application/OrderQueries.php`
- `src/Orders/Application/ListOrdersInput.php`
- `src/Orders/Infrastructure/SqlOrderQueries.php`
- `src/Orders/EntryPoints/OrderRoutes.php`
- `tests/Orders/Domain/OrderTest.php`
- `tests/Orders/EntryPoints/OrderRoutesTest.php`
- `src/Orders/Application/ProductGateway.php`
- `src/Orders/Infrastructure/SqlProductGateway.php`
- `src/Orders/Domain/OrderedProduct.php`
- `src/Orders/Application/PlaceOrder.php`

## `src/Orders/Application/CancelOrder.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class CancelOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): OrderView
    {
        $order = $this->orders->get($orderId, new CustomerId($caller->id));
        $order->cancel();
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
```

## `src/Orders/Application/ShipOrder.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class ShipOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): OrderView
    {
        $order = $this->orders->getAny($orderId);
        $order->ship();
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
```

## `src/Orders/Application/OrderQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Domain\ListOf;

interface OrderQueries
{
    public function getOrder(Caller $caller, OrderId $orderId): OrderView;

    /** @return Page<OrderView> */
    #[ListOf(OrderView::class)]
    public function listOrders(Caller $caller, ListOrdersInput $input): Page;
}
```

## `src/Orders/Application/ListOrdersInput.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderStatus;
use Orbel\Application\PageRequest;
use Orbel\Validation\OneOf;

final class ListOrdersInput
{
    public PageRequest $page;

    public ?OrderStatus $status = null;

    #[OneOf('placedAt', '-placedAt')]
    public string $sort = '-placedAt';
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

## `src/Orders/EntryPoints/OrderRoutes.php`

```php
<?php

declare(strict_types=1);

use App\Orders\Application\CancelOrder;
use App\Orders\Application\OrderQueries;
use App\Orders\Application\PlaceOrder;
use App\Orders\Application\ShipOrder;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/orders', PlaceOrder::class, 201);
Route::get('/v1/orders', OrderQueries::class, 'listOrders');
Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder');
Route::post('/v1/orders/{orderId}/cancel', CancelOrder::class);
Route::post('/v1/orders/{orderId}/ship', ShipOrder::class)->guard(TeamOnly::class);
```

## `tests/Orders/Domain/OrderTest.php`

```php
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
```

## `tests/Orders/EntryPoints/OrderRoutesTest.php`

```php
<?php

declare(strict_types=1);

namespace App\Tests\Orders\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class OrderRoutesTest extends TestCase
{
    private const array BOOK = ['name' => 'Book', 'price' => ['amount' => 12_00, 'currency' => 'EUR']];

    private TestProject $api;

    private string $tom;

    private string $book;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
        $this->book = $this->api->as($this->tom)->post('/v1/products', self::BOOK)->body['id'];
    }

    public function testAnOrderHas100LinesAtMost(): void
    {
        self::assertSame(201, $this->place('ann', 100)->status);
        self::assertSame(422, $this->place('ann', 101)->status);
    }

    public function testThePriceIsTheOneOfTheProduct(): void
    {
        self::assertSame(['amount' => 24_00, 'currency' => 'EUR'], $this->place('ann', 2)->body['total']);
    }

    public function testOnlyTheCustomerSeesAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(404, $this->api->as('ben')->get("/v1/orders/{$order}")->status);
        self::assertSame('placed', $this->api->as('ann')->get("/v1/orders/{$order}")->body['status']);
    }

    public function testOnlyTheCustomerListsTheirOrders(): void
    {
        $this->place('ann');

        self::assertSame([], $this->api->as('ben')->get('/v1/orders')->body['items']);
        self::assertCount(1, $this->api->as('ann')->get('/v1/orders')->body['items']);
    }

    public function testTheLastOrderComesFirst(): void
    {
        $orders = [];

        foreach ([1, 2, 3] as $lines) {
            $orders[] = $this->place('ann', $lines)->body['id'];
            $this->api->advanceClock('1 minute');
        }

        self::assertSame(array_reverse($orders), $this->listed('/v1/orders'));
        self::assertSame($orders, $this->listed('/v1/orders?sort=placedAt'));
    }

    public function testTheListKeepsOnlyTheStatusThatIsAsked(): void
    {
        $order = $this->place('ann')->body['id'];
        $this->place('ann');
        $this->api->as('ann')->post("/v1/orders/{$order}/cancel");

        self::assertSame([$order], $this->listed('/v1/orders?status=cancelled'));
    }

    public function testOnlyTheCustomerCancelsAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(404, $this->api->as('ben')->post("/v1/orders/{$order}/cancel")->status);
        self::assertSame('cancelled', $this->api->as('ann')->post("/v1/orders/{$order}/cancel")->body['status']);
    }

    public function testOnlyTheTeamShipsAnOrder(): void
    {
        $order = $this->place('ann')->body['id'];

        self::assertSame(403, $this->api->as('ann')->post("/v1/orders/{$order}/ship")->status);
        self::assertSame('shipped', $this->api->as($this->tom)->post("/v1/orders/{$order}/ship")->body['status']);
    }

    /** @return list<string> */
    private function listed(string $address): array
    {
        return array_column($this->api->as('ann')->get($address)->body['items'], 'id');
    }

    private function place(string $customer, int $lines = 1): TestAnswer
    {
        $line = ['productId' => $this->book, 'quantity' => 1];

        return $this->api->as($customer)->post('/v1/orders', ['lines' => array_fill(0, $lines, $line)]);
    }
}
```

# A question to another domain

An order needs the name and the price of each product. The action asks, the entity decides.

## `src/Orders/Application/ProductGateway.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderedProduct;
use App\Orders\Domain\ProductId;

interface ProductGateway
{
    /**
     * @param list<ProductId> $ids
     * @return list<OrderedProduct>
     */
    public function listProducts(array $ids): array;
}
```

## `src/Orders/Infrastructure/SqlProductGateway.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\ProductGateway;
use App\Orders\Domain\OrderedProduct;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlProductGateway implements ProductGateway
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function listProducts(array $ids): array
    {
        return $this->reads->list(OrderedProduct::class, 'FROM products WHERE id IN (?)', $ids);
    }
}
```

## `src/Orders/Domain/OrderedProduct.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain;

use Orbel\Domain\ValueObject;

final readonly class OrderedProduct extends ValueObject
{
    public function __construct(
        public ProductId $id,
        public string $name,
        public Money $price,
        public bool $isForSale,
    ) {}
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
