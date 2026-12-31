<?php

declare(strict_types=1);

namespace Orbel\Security;

/**
 * What the core and the package `auth` ask of the domain of the users. One class of its infrastructure answers.
 * Each method that receives a `$userId` refuses the one of nobody, with an error of the domain.
 */
interface UserProvider
{
    /** @return ?string the identifier of the user, null when nobody has this email */
    public function findByEmail(string $email): ?string;

    /** @return ?string null when this user has none */
    public function getEmail(string $userId): ?string;

    public function hasPassword(string $userId): bool;

    /** Refuses a user who cannot sign in any more, such as a suspended one, with an error of the domain. */
    public function checkCanSignIn(string $userId): void;

    public function changePassword(string $userId, string $passwordHash): void;

    public function changeEmail(string $userId, string $email): void;
}
