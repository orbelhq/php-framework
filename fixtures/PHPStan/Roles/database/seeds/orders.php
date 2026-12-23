<?php

declare(strict_types=1);

use App\Orders\CreateParams;
use App\Orders\OrderResponse;
use App\Orders\OrderService;
use Orbel\Data\Seeder;

return static function (Seeder $seeder, OrderService $orders, CreateParams $params, OrderResponse $response): void {};
