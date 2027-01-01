<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Directory;

use DateTimeImmutable;
use Orbel\Security\TokenRefused;
use Orbel\Security\TokenVerifier;
use Override;

/** The company signs `eyJh.ada==` for Ada, and nothing for the others. */
final readonly class DirectoryTokens implements TokenVerifier
{
    #[Override]
    public function userIdIn(string $token, DateTimeImmutable $now): string
    {
        return ['eyJh.ada==' => 'ada', 'eyJh.system==' => 'system'][$token]
            ?? throw new TokenRefused('token_expired');
    }
}
