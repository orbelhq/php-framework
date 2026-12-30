<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use Orbel\Security\BearerToken;
use Orbel\Security\SignedInUsers;
use Override;

/**
 * The people of a test, signed in as soon as it names them.
 *
 * @internal
 */
final class TestUsers implements SignedInUsers
{
    /** @var array<string, string> the identifiers by hash of a token */
    private array $ids = [];

    /** @return string the header that shows who calls */
    public function signIn(string $userId): string
    {
        $token = BearerToken::random();
        $this->ids[$token->hash] = $userId;

        return "Bearer {$token->value}";
    }

    #[Override]
    public function userId(string $tokenHash, DateTimeImmutable $now): string
    {
        return $this->ids[$tokenHash] ?? '';
    }
}
