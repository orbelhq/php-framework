<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class CallerCheck
{
    /** @param ?SignedInUsers $users null when no action of the project opens a session */
    public function __construct(private ClockInterface $clock, private ?SignedInUsers $users) {}

    /** @return Caller without an identifier when this header opens nothing */
    public function caller(string $authorization, string $address): Caller
    {
        $now = $this->clock->now();
        $token = BearerToken::in($authorization);
        $userId = $token === null ? null : $this->users?->userId($token->hash, $now);

        return new Caller($now, $userId ?? '', $address);
    }
}
