<?php

declare(strict_types=1);

namespace Shop\Infrastructure;

use Shop\Domain\User;
use Shop\Interface\UserResource;

final class LayersUnderTheRoot
{
    public function names(): string
    {
        return User::class . UserResource::class;
    }
}
