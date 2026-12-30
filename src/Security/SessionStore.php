<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;

/** @internal */
interface SessionStore
{
    /** It also ends the oldest one of a user who has too many. */
    public function add(string $tokenHash, Session $session): void;

    /** @return string the identifier of the user, empty when this session is over */
    public function userId(string $tokenHash, DateTimeImmutable $now): string;

    public function remove(string $tokenHash): void;

    /** @return bool whether this user has it */
    public function removeOne(string $userId, SessionId $id): bool;

    /** The action stores nothing when they cannot be ended (J3). */
    public function removeAll(string $userId): void;
}
