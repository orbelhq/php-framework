<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * Knows the tokens of the users who have their account in another service.
 *
 * @internal
 */
interface TokenVerifier
{
    /** @throws TokenRefused when it proves nobody */
    public function userIdIn(#[SensitiveParameter] string $token, DateTimeImmutable $now): string;
}
