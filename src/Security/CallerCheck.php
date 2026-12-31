<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;
use Orbel\Security\Session\BearerToken;
use Orbel\Security\Session\SignedInUsers;
use Psr\Clock\ClockInterface;

/** @internal */
final readonly class CallerCheck
{
    /** @param ?SignedInUsers $users null when no action of the project opens a session */
    public function __construct(private ClockInterface $clock, private ?SignedInUsers $users) {}

    /** @return Authentication of nobody when this header opens nothing */
    public function authenticate(string $authorization, string $address): Authentication
    {
        $now = $this->clock->now();
        $token = BearerToken::in($authorization);
        $user = $token === null ? null : $this->users?->find($token->hash, $now);

        return new Authentication(new Caller($now, $user->id ?? '', $address), $user);
    }
}
