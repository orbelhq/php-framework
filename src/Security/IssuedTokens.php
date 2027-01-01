<?php

declare(strict_types=1);

namespace Orbel\Security;

/**
 * Tokens that one service gives: a program can send its user there to sign in.
 *
 * @internal
 */
interface IssuedTokens extends TokenVerifier
{
    /** @return string its address, as the claim `iss` of each token says it */
    public function issuer(): string;
}
