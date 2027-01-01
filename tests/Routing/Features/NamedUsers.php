<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Features;

use DateTimeImmutable;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\Session\SignedInUser;
use Orbel\Security\Session\SignedInUsers;
use Override;

final readonly class NamedUsers implements SignedInUsers
{
    /** @return string as the header `Authorization` gives it */
    public static function tokenOf(string $name): string
    {
        return 'Bearer ' . str_pad($name, 43, '-');
    }

    #[Override]
    public function find(string $tokenHash, DateTimeImmutable $now): ?SignedInUser
    {
        $isIt = static fn(string $name): bool => BearerToken::in(self::tokenOf($name))?->hash === $tokenHash;
        $name = array_find(['ann', 'bob'], $isIt);

        return $name === null ? null : new SignedInUser($name, $now, 'password');
    }
}
