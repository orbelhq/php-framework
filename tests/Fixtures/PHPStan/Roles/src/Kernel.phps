<?php

declare(strict_types=1);

namespace App;

use App\Orders\OrderResponse;
use Orbel\Data\Tables;

final readonly class Kernel
{
    public function __construct(private Tables $tables, private OrderResponse $response) {}
}
