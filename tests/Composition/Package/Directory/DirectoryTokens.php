<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Directory;

use DateTimeImmutable;
use Orbel\Security\IssuedTokens;
use Orbel\Security\TokenRefused;
use Override;

/** The company signs `eyJh.ada==` for Ada, and nothing for the others. */
final readonly class DirectoryTokens implements IssuedTokens
{
    #[Override]
    public function issuer(): string
    {
        return 'https://login.example.com';
    }

    #[Override]
    public function userIdIn(string $token, DateTimeImmutable $now): string
    {
        return ['eyJh.ada==' => 'ada', 'eyJh.system==' => 'system'][$token]
            ?? throw new TokenRefused('token_expired');
    }
}
