<?php

declare(strict_types=1);

namespace App\Orders;

use App\Users\User;
use App\Users\UserController;
use App\Users\UserService;
use Orbel\Doctrine\Entities;
use Orbel\Http\Created;
use Vendor\Orders\OrderController as VendorController;

final readonly class OrderController
{
    public function __construct(private OrderService $service, private Entities $entities) {}

    public function show(User $user, UserService $users, UserController $controller): OrderResponse {}

    public function create(Created $created, OrderRoutes $routes, VendorController $other): void {}
}
