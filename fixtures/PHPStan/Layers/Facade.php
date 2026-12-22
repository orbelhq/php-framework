<?php

declare(strict_types=1);

namespace Shop\Users;

use Shop\Catalog\Interface\ProductResource;
use Shop\Users\Application\UserService;
use Shop\Users\Domain\User;
use Shop\Users\Infrastructure\UserRepository;
use Shop\Users\Interface\UserResource;

final class Users
{
    public function names(): string
    {
        return ProductResource::class . Users::class . User::class
            . UserService::class
            . UserRepository::class
            . UserResource::class;
    }
}
