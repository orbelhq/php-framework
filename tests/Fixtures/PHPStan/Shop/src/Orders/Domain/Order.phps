<?php

declare(strict_types=1);

namespace App\Orders\Domain;

final readonly class Order
{
    public function __construct(public int $id) {}

    public static function next(Orders $orders): self
    {
        return $orders->find(1);
    }
}
