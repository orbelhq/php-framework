<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\Session\SignedInUsers;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class CallerCheck
{
    /** RFC 6750, section 2.1. */
    private const string TOKEN_OF_A_SERVICE = '#\ABearer +([\w.~+/-]+=*)\z#i';

    /**
     * @param ?SignedInUsers $users null when no action of the project opens a session
     * @param ?TokenVerifier $outsideAccounts null when the users have their account in this project
     */
    public function __construct(
        private ClockInterface $clock,
        private ?SignedInUsers $users,
        private ?TokenVerifier $outsideAccounts = null,
    ) {}

    /** @return Authentication of nobody when this header opens nothing */
    public function authenticate(string $authorization, string $address): Authentication
    {
        $now = $this->clock->now();
        $token = BearerToken::in($authorization);
        $user = $token === null ? null : $this->users?->find($token->hash, $now);

        try {
            $userId = $user->id ?? $this->outsideUserId($authorization, $now);
        } catch (TokenRefused $refused) {
            return new Authentication(new Caller($now, '', $address), refusal: $refused->reason);
        }

        return new Authentication(new Caller($now, $userId, $address), $user);
    }

    /** The core keeps one name for itself (J67). */
    private function outsideUserId(string $authorization, DateTimeImmutable $now): string
    {
        if (preg_match(self::TOKEN_OF_A_SERVICE, $authorization, $found) !== 1) {
            return '';
        }

        $userId = $this->outsideAccounts?->userIdIn($found[1], $now) ?? '';

        return $userId === Caller::SYSTEM ? throw new TokenRefused(TokenRefused::INVALID) : $userId;
    }
}
