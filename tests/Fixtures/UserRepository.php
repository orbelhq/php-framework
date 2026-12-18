<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

final class UserRepository
{
    private const USERS = [1 => 'Ada', 2 => 'Grace'];

    public function find(int $id): ?string
    {
        return self::USERS[$id] ?? null;
    }
}
