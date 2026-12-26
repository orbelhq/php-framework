<?php

declare(strict_types=1);

namespace App\Orders\Domain;

interface Payments
{
    public function pay(Order $order): void;
}
