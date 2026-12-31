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
