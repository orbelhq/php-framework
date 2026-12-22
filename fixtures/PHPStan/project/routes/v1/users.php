<?php

declare(strict_types=1);

use Orbel\Database\Database;
use Shop\Http\RequireAdmin;
use Shop\Users\Application\UserService;
use Shop\Users\Domain\User;
use Shop\Users\Infrastructure\UserRepository;
use Shop\Users\Interface\UserController;
use Shop\Users\Users;

return static fn(): string => User::class . Users::class . RequireAdmin::class
    . UserController::class
    . Database::class
    . UserService::class
    . UserRepository::class;
