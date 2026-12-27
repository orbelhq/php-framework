<?php

declare(strict_types=1);

namespace App;

use App\Orders\OrderResponse;
use Orbel\Doctrine\Entities;

final readonly class Kernel
{
    public function __construct(private Entities $entities, private OrderResponse $response) {}
}
