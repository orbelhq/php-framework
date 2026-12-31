<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;
use Orbel\Decimal\Decimal;

final readonly class MarkOrderPaid
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, MarkOrderPaidInput $input): void
    {
        $order = $this->orders->get($input->orderId);
        $order->receivePayment($input->amount, $input->method, $input->tip ?? new Decimal(0));
        $this->orders->save($order);
    }
}
