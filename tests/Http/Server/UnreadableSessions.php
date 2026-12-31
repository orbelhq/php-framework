<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use DateTimeImmutable;
use Orbel\Security\SessionsUnavailable;
use Orbel\Security\SignedInUsers;
use Override;

final readonly class UnreadableSessions implements SignedInUsers
{
    #[Override]
    public function userId(string $tokenHash, DateTimeImmutable $now): string
    {
        throw new SessionsUnavailable();
    }
}
