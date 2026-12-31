<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use DateTimeImmutable;
use Orbel\Security\Session\SessionsUnavailable;
use Orbel\Security\Session\SignedInUsers;
use Override;

final readonly class UnreadableSessions implements SignedInUsers
{
    #[Override]
    public function find(string $tokenHash, DateTimeImmutable $now): never
    {
        throw new SessionsUnavailable();
    }
}
