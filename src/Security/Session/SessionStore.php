<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

/** @internal */
interface SessionStore extends SignedInUsers, OpenSessions
{
    /** It also ends the oldest one of a user who has too many. */
    public function add(string $tokenHash, Session $session): void;

    public function remove(string $tokenHash): void;

    /** @return bool whether this user has it */
    public function removeOne(string $userId, SessionId $id): bool;

    /** The action stores nothing when they cannot be ended (J3). */
    public function removeAll(string $userId): void;
}
