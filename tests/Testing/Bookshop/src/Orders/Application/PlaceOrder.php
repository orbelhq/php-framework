<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\Order;
use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
use Bookshop\Orders\Domain\PaymentGateway;
use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;

final readonly class PlaceOrder
{
    public function __construct(
        private OrderRepository $orders,
        private PaymentGateway $payments,
        private UnitOfWork $unitOfWork,
    ) {}

    public function run(Caller $caller, PlaceOrderInput $input): OrderView
    {
        $this->payments->pay($input->title);
        $order = Order::place(OrderId::new(), $caller->id, $input->title);
        $this->unitOfWork->run(fn() => $this->orders->save($order));

        return OrderView::of($order);
    }
}
