<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Domain\Order;
use App\Orders\Domain\Payments;

final readonly class CardPayments implements Payments
{
    public function pay(Order $order): void {}
}
