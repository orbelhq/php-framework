<?php

declare(strict_types=1);

namespace App\Badges\Application;

interface UserGateway
{
    public function canSignIn(string $userId): bool;
}
