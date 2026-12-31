<?php

declare(strict_types=1);

namespace App\Badges\Infrastructure;

use App\Badges\Application\UserGateway;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlUserGateway implements UserGateway
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function canSignIn(string $userId): bool
    {
        return $this->reads->rows('SELECT id FROM users WHERE id = ? AND is_suspended = ?', $userId, false) !== [];
    }
}
