<?php

declare(strict_types=1);

namespace Orbel\Security;

/**
 * What the project and its packages keep next to the sessions of a user.
 *
 * @internal
 */
final readonly class AccountParts
{
    /**
     * @param list<AccountPart> $endedWithSessions such as the PINs
     * @param list<AccountPart> $endedByNewPassword such as the passkeys, that a thief may have added (J32)
     */
    public function __construct(public array $endedWithSessions = [], public array $endedByNewPassword = []) {}
}
