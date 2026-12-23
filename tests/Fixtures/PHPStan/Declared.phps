<?php

declare(strict_types=1);

namespace Shop;

use Orbel\Routing\Group;
use Orbel\Routing\Route;

final readonly class Order
{
    public function __construct(public string $id, public string $customer, public int $total, public int $version) {}
}

final readonly class Checkout
{
    public function __construct(private Order $order, private Order $other, private Order $third, public Order $last) {}

    public function __invoke(Order $first, Order $second, Order $third, Order $fourth): void {}
}

final readonly class Checked
{
    public function __construct(public string $id, public string $customer, public int $total, public int $version)
    {
        assert($total > 0);
    }
}

final class Draft
{
    public function __construct(public string $id, public string $customer, public int $total, public int $version) {}
}

final class Handlers
{
    public static function start(): void
    {
        set_error_handler(static fn(int $level, string $message, string $file, int $line): bool => array_any(
            [$level, $line],
            static fn(int $one, int $two, int $three, int $four): bool => $one > 0,
        ));
        array_map(static fn(int $one, int $two, int $three, int $four): int => $one, [1], [2], [3], [4]);
    }
}

final class OrderRoutes
{
    /**
     * @return list<Route|Group>
     */
    public static function all(): array
    {
        return [
            Route::group('/admin'),
            Route::get('/orders/1', [OrderController::class, 'show'])
                ->summary('Show the order 1'),
            Route::get('/orders/2', [OrderController::class, 'show'])
                ->summary('Show the order 2'),
            Route::get('/orders/3', [OrderController::class, 'show'])
                ->summary('Show the order 3'),
            Route::get('/orders/4', [OrderController::class, 'show'])
                ->summary('Show the order 4'),
            Route::get('/orders/5', [OrderController::class, 'show'])
                ->summary('Show the order 5'),
            Route::get('/orders/6', [OrderController::class, 'show'])
                ->summary('Show the order 6'),
            Route::get('/orders/7', [OrderController::class, 'show'])
                ->summary('Show the order 7'),
            Route::get('/orders/8', [OrderController::class, 'show'])
                ->summary('Show the order 8'),
            Route::get('/orders/9', [OrderController::class, 'show'])
                ->summary('Show the order 9'),
            Route::get('/orders/10', [OrderController::class, 'show'])
                ->summary('Show the order 10'),
        ];
    }

    /**
     * @return list<Route>
     */
    public static function written(): array
    {
        return [
            Route::get('/closed', static fn(): string => 'closed'),
            Route::get('/orders/1', [OrderController::class, 'show'])
                ->summary('Show the order 1'),
            Route::get('/orders/2', [OrderController::class, 'show'])
                ->summary('Show the order 2'),
            Route::get('/orders/3', [OrderController::class, 'show'])
                ->summary('Show the order 3'),
            Route::get('/orders/4', [OrderController::class, 'show'])
                ->summary('Show the order 4'),
            Route::get('/orders/5', [OrderController::class, 'show'])
                ->summary('Show the order 5'),
            Route::get('/orders/6', [OrderController::class, 'show'])
                ->summary('Show the order 6'),
            Route::get('/orders/7', [OrderController::class, 'show'])
                ->summary('Show the order 7'),
            Route::get('/orders/8', [OrderController::class, 'show'])
                ->summary('Show the order 8'),
            Route::get('/orders/9', [OrderController::class, 'show'])
                ->summary('Show the order 9'),
            Route::get('/orders/10', [OrderController::class, 'show'])
                ->summary('Show the order 10'),
        ];
    }

    /**
     * @return list<Route>
     */
    public static function counted(): array
    {
        $first = 'orders';

        return [
            Route::get('/orders/1', [OrderController::class, 'show'])
                ->summary('Show the order 1'),
            Route::get('/orders/2', [OrderController::class, 'show'])
                ->summary('Show the order 2'),
            Route::get('/orders/3', [OrderController::class, 'show'])
                ->summary('Show the order 3'),
            Route::get('/orders/4', [OrderController::class, 'show'])
                ->summary('Show the order 4'),
            Route::get('/orders/5', [OrderController::class, 'show'])
                ->summary('Show the order 5'),
            Route::get('/orders/6', [OrderController::class, 'show'])
                ->summary('Show the order 6'),
            Route::get('/orders/7', [OrderController::class, 'show'])
                ->summary('Show the order 7'),
            Route::get('/orders/8', [OrderController::class, 'show'])
                ->summary('Show the order 8'),
            Route::get('/orders/9', [OrderController::class, 'show'])
                ->summary('Show the order 9'),
            Route::get('/orders/10', [OrderController::class, 'show'])
                ->summary('Show the order 10'),
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function mixed(): array
    {
        return [
            'orders',
            Route::get('/orders/1', [OrderController::class, 'show'])
                ->summary('Show the order 1'),
            Route::get('/orders/2', [OrderController::class, 'show'])
                ->summary('Show the order 2'),
            Route::get('/orders/3', [OrderController::class, 'show'])
                ->summary('Show the order 3'),
            Route::get('/orders/4', [OrderController::class, 'show'])
                ->summary('Show the order 4'),
            Route::get('/orders/5', [OrderController::class, 'show'])
                ->summary('Show the order 5'),
            Route::get('/orders/6', [OrderController::class, 'show'])
                ->summary('Show the order 6'),
            Route::get('/orders/7', [OrderController::class, 'show'])
                ->summary('Show the order 7'),
            Route::get('/orders/8', [OrderController::class, 'show'])
                ->summary('Show the order 8'),
            Route::get('/orders/9', [OrderController::class, 'show'])
                ->summary('Show the order 9'),
            Route::get('/orders/10', [OrderController::class, 'show'])
                ->summary('Show the order 10'),
        ];
    }
}

final class WrongHandler
{
    public static function start(): void
    {
        set_error_handler(static fn(int $level, string $message, string $file, int $line, int $more): bool => true);
    }
}
