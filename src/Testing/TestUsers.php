<?php

declare(strict_types=1);

namespace Orbel\Testing;

use DateTimeImmutable;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\Session\OpenSessions;
use Orbel\Security\Session\SignedInUser;
use Orbel\Security\Session\SignedInUsers;
use Override;

/**
 * The people of a test, signed in as soon as it names them.
 *
 * @internal
 */
final class TestUsers implements SignedInUsers, OpenSessions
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
    public function find(string $tokenHash, DateTimeImmutable $now): ?SignedInUser
    {
        return isset($this->ids[$tokenHash]) ? new SignedInUser($this->ids[$tokenHash], $now, 'password') : null;
    }

    #[Override]
    public function openOf(string $userId, DateTimeImmutable $now): array
    {
        return array_map(strval(...), array_keys($this->ids, $userId, strict: true));
    }
}
